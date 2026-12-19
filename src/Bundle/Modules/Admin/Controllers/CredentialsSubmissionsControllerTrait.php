<?php

declare(strict_types=1);

namespace Marktic\Credentials\Bundle\Modules\Admin\Controllers;

use Marktic\Credentials\Bundle\Modules\Admin\Controllers\Behaviours\HasParentRecordControllerTrait;
use Marktic\Credentials\Bundle\Modules\Admin\Controllers\Behaviours\HasCredentialsParentSiblingsTrait;
use Marktic\Credentials\CredentialRequirements\Actions\Find\FindRequirementsByParent;
use Marktic\Credentials\CredentialRequirements\Models\CredentialRequirement;
use Marktic\Credentials\CredentialSubmissions\Actions\Create\CreateSubmission;
use Marktic\Credentials\CredentialSubmissions\Actions\Find\FindOldestPendingSubmission;
use Marktic\Credentials\CredentialSubmissions\Actions\Update\ApproveSubmission;
use Marktic\Credentials\CredentialSubmissions\Actions\Update\RejectSubmission;
use Marktic\Credentials\CredentialSubmissions\Models\CredentialSubmission;
use Marktic\Credentials\Utility\CredentialsModels;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * Trait CredentialSubmissionsControllerTrait
 * @package Marktic\Credentials\Bundle\Modules\Admin\Controllers
 */
trait CredentialsSubmissionsControllerTrait
{
    use AbstractCredentialsControllerTrait;
    use HasParentRecordControllerTrait;
    use HasCredentialsParentSiblingsTrait;
    use \ByTIC\Controllers\Behaviors\HasStatus {
        changeSmartPropertyValueUpdate as changeSmartPropertyValueUpdateParent;
    }

    public function view()
    {
        $item = $this->getModelFromRequest();
        $this->initViewStatuses();
        $this->payload()->with([
            'item' => $item
        ]);
    }

    public function move(): void
    {
        $request = $this->getRequest();
        if (!$request->isMethod('POST')) {
            throw new MethodNotAllowedHttpException(['POST']);
        }
        $token = $request->request->get('_token');
        if (!is_string($token) || !hash_equals($this->credentialsMoveToken(), $token)) {
            throw $this->createAccessDeniedException();
        }

        $item = $this->getModelFromRequest();
        $parent = $item->getParentRecord();
        $destination = null;
        $destinationType = $request->request->get('destination_type');
        $destinationId = $request->request->get('destination_id');
        foreach ($this->getCredentialsParentSiblings($parent) as $sibling) {
            if (is_string($destinationType) && is_scalar($destinationId)
                && $sibling->getManager()->getMorphName() === $destinationType
                && (string) $sibling->id === (string) $destinationId
                && ($destinationType !== $parent->getManager()->getMorphName()
                    || (string) $destinationId !== (string) $parent->id)) {
                $destination = $sibling;
                break;
            }
        }
        if ($destination === null) {
            throw $this->createAccessDeniedException();
        }

        $repository = CredentialsModels::submissions();
        $credentials = CredentialsModels::credentials();
        $requirements = CredentialsModels::requirements();
        $db = $repository->getDB();
        if ($db !== $credentials->getDB() || $db !== $requirements->getDB()) {
            throw new \RuntimeException('Moving a credential requires a shared database connection.');
        }

        $adapter = $db->getAdapter();
        if ($adapter->execute('START TRANSACTION') === false) {
            throw new \RuntimeException('Could not start the credential move transaction.');
        }
        try {
            // Serialize moves for this requirement and credential before checking for conflicts.
            foreach ([[$requirements, $item->credential_requirement_id], [$credentials, $item->credential_credential_id]] as [$manager, $id]) {
                if ($adapter->execute('SELECT id FROM `' . $manager->getTable() . '` WHERE id = ' . (int) $id . ' FOR UPDATE') === false) {
                    throw new \RuntimeException('Could not lock the credential move records.');
                }
            }

            $fresh = $repository->findOneByParams(['where' => [['id = ?', $item->id]]]);
            if (!$fresh || (string) $fresh->parent_id !== (string) $parent->id
                || $fresh->parent_type !== $parent->getManager()->getMorphName()
                || (string) $fresh->credential_requirement_id !== (string) $item->credential_requirement_id
                || (string) $fresh->credential_credential_id !== (string) $item->credential_credential_id) {
                throw new HttpException(409, translator()->trans('mkt_credentials-submissions.move.changed'));
            }
            $conflict = $repository->findOneByParams(['where' => [
                ['parent_type = ?', $destinationType],
                ['parent_id = ?', $destinationId],
                ['credential_requirement_id = ?', $fresh->credential_requirement_id],
            ]]);
            $otherSubmission = $repository->findOneByParams(['where' => [
                ['credential_credential_id = ?', $fresh->credential_credential_id],
                ['id != ?', $fresh->id],
            ]]);
            $credential = $credentials->findOneByParams(['where' => [['id = ?', $fresh->credential_credential_id]]]);
            if ($conflict || $otherSubmission || !$credential
                || (string) $credential->parent_id !== (string) $parent->id
                || $credential->parent_type !== $parent->getManager()->getMorphName()) {
                throw new HttpException(409, translator()->trans('mkt_credentials-submissions.move.conflict'));
            }

            $fresh->populateFromParentRecord($destination);
            $credential->populateFromParentRecord($destination);
            if ($fresh->update() === false || $credential->update() === false) {
                throw new \RuntimeException('Could not save the credential move.');
            }
            $savedSubmission = $repository->findOneByParams(['where' => [
                ['id = ?', $fresh->id],
                ['parent_type = ?', $destinationType],
                ['parent_id = ?', $destinationId],
            ]]);
            $savedCredential = $credentials->findOneByParams(['where' => [
                ['id = ?', $credential->id],
                ['parent_type = ?', $destinationType],
                ['parent_id = ?', $destinationId],
            ]]);
            if (!$savedSubmission || !$savedCredential) {
                throw new \RuntimeException('Could not verify the credential move.');
            }
            if ($adapter->execute('COMMIT') === false) {
                throw new \RuntimeException('Could not commit the credential move.');
            }
        } catch (\Throwable $e) {
            $adapter->execute('ROLLBACK');
            throw $e;
        }

        $this->redirect($destination->getURL());
    }

    public function validate(): void
    {
        $submissionsRepository = CredentialsModels::submissions();

        $skip = array_values(array_filter(array_map('intval', (array) $this->getRequest()->get('skip', []))));

        $action = $this->getRequest()->get('action');
        $itemId = (int) $this->getRequest()->get('item_id');

        if ($action && $itemId > 0) {
            $submission = $submissionsRepository->findOne($itemId);
            if ($submission instanceof CredentialSubmission) {
                if ($action === 'approve') {
                    $domainAction = ApproveSubmission::for($submission);
                } elseif ($action === 'reject') {
                    $domainAction = RejectSubmission::for($submission);
                }

                $user = null;
                if (method_exists($this, 'getUser')) {
                    $user = $this->getUser();
                } elseif (method_exists($this, '_getUser')) {
                   $user = $this->_getUser();
                }
                $domainAction->withModerator($user);
                $domainAction->execute();
            }
            $validateUrl = $submissionsRepository->compileURL('validate', !empty($skip) ? ['skip' => $skip] : []);
            $this->redirect($validateUrl);
            return;
        }

        $item = (new FindOldestPendingSubmission())->excludingIds($skip)->fetch();

        $this->payload()->with([
            'item' => $item,
            'skip' => $skip,
        ]);
    }

    public function add()
    {
        $parent = $this->getCredentialsParentFromRequest();
        $requirement = $this->getCredentialsRequirementFromRequest();

        if ($this->getRequest()->isMethod('POST')) {
            /** @var \Symfony\Component\HttpFoundation\File\UploadedFile|null $uploadedFile */
            $uploadedFile = $this->getRequest()->files->get('credential_file');

            if ($requirement === null) {
                $requirementId = $this->getRequest()->get('credential_requirement_id');
                $requirement = $requirementId
                    ? CredentialsModels::requirements()->findOne($requirementId)
                    : null;
            }

            if (!$requirement instanceof CredentialRequirement) {
                $requirements = FindRequirementsByParent::for($parent)->thatIsActive()->fetch();
                $this->payload()->with([
                    'parent' => $parent,
                    'requirement' => null,
                    'requirements' => $requirements,
                    'error' => translator()->trans('credential_requirement_required'),
                ]);
                return;
            }

            try {
                $action = CreateSubmission::for($parent)->withRequirement($requirement);

                if ($uploadedFile !== null) {
                    $action->withUploadedFile($uploadedFile);
                }

                $action->create();
            } catch (\Exception $e) {
                $requirements = FindRequirementsByParent::for($parent)->thatIsActive()->fetch();
                $this->payload()->with([
                    'parent' => $parent,
                    'requirement' => $requirement,
                    'requirements' => $requirements,
                    'error' => $e->getMessage(),
                ]);
                return;
            }

            $this->redirect($parent->getURL());
            return;
        }

        $requirements = FindRequirementsByParent::for($parent)->thatIsActive()->fetch();

        $this->payload()->with([
            'parent' => $parent,
            'requirement' => $requirement,
            'requirements' => $requirements,
        ]);
    }

    protected function getCredentialsRequirementFromRequest(): ?CredentialRequirement
    {
        $requirementId = $this->getRequest()->get('credential_requirement_id');
        if (!$requirementId) {
            return null;
        }
        $requirement = CredentialsModels::requirements()->findOne($requirementId);
        return ($requirement instanceof CredentialRequirement) ? $requirement : null;
    }

    protected function changeSmartPropertyValueUpdate($definitionName, $item, $value)
    {
        $this->changeSmartPropertyValueUpdateParent($definitionName, $item, $value);
    }

    protected function generateModelName(): string
    {
        return CredentialsModels::submissionsClass();
    }
}

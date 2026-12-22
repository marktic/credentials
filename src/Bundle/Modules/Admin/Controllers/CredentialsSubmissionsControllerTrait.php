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
use Marktic\Credentials\CredentialSubmissions\Actions\Update\MoveSubmission;
use Marktic\Credentials\CredentialSubmissions\Actions\Update\MoveSubmissionConflict;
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
    use \ByTIC\Controllers\Behaviors\HasStatus;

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

        try {
            MoveSubmission::for($item)->to($destination)->execute();
        } catch (MoveSubmissionConflict $e) {
            $reason = $e->getCode() === MoveSubmissionConflict::CHANGED ? 'changed' : 'conflict';
            throw new HttpException(409, translator()->trans('mkt_credentials-submissions.move.' . $reason), $e);
        }

        $this->redirect($destination->getURL());
    }

    public function validate(): void
    {
        $submissionsRepository = CredentialsModels::submissions();
        $request = $this->getRequest();

        $query = $request->query->all();
        $skip = array_values(array_filter(array_map('intval', (array) ($query['skip'] ?? []))));

        $action = $request->query->get('action');
        $itemId = (int) $request->query->get('item_id');

        if ($action !== null && !in_array($action, ['approve', 'reject'], true)) {
            $validateUrl = $submissionsRepository->compileURL('validate', !empty($skip) ? ['skip' => $skip] : []);
            $this->redirect($validateUrl);
            return;
        }

        if (in_array($action, ['approve', 'reject'], true) && $itemId > 0) {
            $submission = $submissionsRepository->findOne($itemId);
            if ($submission instanceof CredentialSubmission) {
                switch ($action) {
                    case 'approve':
                        $domainAction = ApproveSubmission::for($submission);
                        break;
                    case 'reject':
                        $domainAction = RejectSubmission::for($submission);
                        break;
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

    protected function generateModelName(): string
    {
        return CredentialsModels::submissionsClass();
    }
}

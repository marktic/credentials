<?php

declare(strict_types=1);

namespace Marktic\Credentials\CredentialSubmissions\Actions\Update;

use Bytic\Actions\Behaviours\HasSubject\HasSubject;
use Marktic\Credentials\CredentialSubmissions\Actions\AbstractAction;
use Marktic\Credentials\CredentialSubmissions\Contracts\ProvidesCredentialOwner;
use Marktic\Credentials\CredentialSubmissions\Models\CredentialSubmission;
use Marktic\Credentials\Utility\CredentialsModels;
use Nip\Records\AbstractModels\Record;
use RuntimeException;
use Throwable;

class MoveSubmission extends AbstractAction
{
    use HasSubject;

    protected ?Record $destination = null;

    public function to(Record $destination): static
    {
        $this->destination = $destination;
        return $this;
    }

    public function execute(): CredentialSubmission
    {
        $item = $this->getSubject();
        $destination = $this->destination;
        if (!$item instanceof CredentialSubmission || !$destination instanceof Record) {
            throw new RuntimeException('A submission and destination are required to move a credential.');
        }

        $parent = $item->getParentRecord();
        $destinationType = $destination->getManager()->getMorphName();
        $destinationId = $destination->id;
        $repository = CredentialsModels::submissions();
        $credentials = CredentialsModels::credentials();
        $requirements = CredentialsModels::requirements();
        $db = $repository->getDB();
        if ($db !== $credentials->getDB() || $db !== $requirements->getDB()) {
            throw new RuntimeException('Moving a credential requires a shared database connection.');
        }

        $adapter = $db->getAdapter();
        if ($adapter->execute('START TRANSACTION') === false) {
            throw new RuntimeException('Could not start the credential move transaction.');
        }
        try {
            // Serialize moves for this requirement and credential before checking for conflicts.
            foreach ([[$requirements, $item->credential_requirement_id], [$credentials, $item->credential_credential_id]] as [$manager, $id]) {
                if ($adapter->execute('SELECT id FROM `' . $manager->getTable() . '` WHERE id = ' . (int) $id . ' FOR UPDATE') === false) {
                    throw new RuntimeException('Could not lock the credential move records.');
                }
            }

            $fresh = $repository->findOneByParams(['where' => [['id = ?', $item->id]]]);
            if (!$fresh || (string) $fresh->parent_id !== (string) $parent->id
                || $fresh->parent_type !== $parent->getManager()->getMorphName()
                || (string) $fresh->credential_requirement_id !== (string) $item->credential_requirement_id
                || (string) $fresh->credential_credential_id !== (string) $item->credential_credential_id) {
                throw new MoveSubmissionConflict('The submission has changed.', MoveSubmissionConflict::CHANGED);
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
            if ($conflict || $otherSubmission || !$credential) {
                throw new MoveSubmissionConflict('The credential cannot be moved.', MoveSubmissionConflict::CONFLICT);
            }

            $ownerType = $credential->parent_type;
            $ownerId = (string) $credential->parent_id;
            $moveCredential = $ownerType === $parent->getManager()->getMorphName()
                && $ownerId === (string) $parent->id;
            if ($moveCredential) {
                $credential->populateFromParentRecord($destination);
                $ownerType = $destinationType;
                $ownerId = $destinationId;
            } elseif (!$this->hasOwner($parent, $ownerType, $ownerId)
                || !$this->hasOwner($destination, $ownerType, $ownerId)) {
                throw new MoveSubmissionConflict('The credential owner does not match.', MoveSubmissionConflict::CONFLICT);
            }

            $fresh->populateFromParentRecord($destination);
            if ($fresh->update() === false || ($moveCredential && $credential->update() === false)) {
                throw new RuntimeException('Could not save the credential move.');
            }
            $savedSubmission = $repository->findOneByParams(['where' => [
                ['id = ?', $fresh->id],
                ['parent_type = ?', $destinationType],
                ['parent_id = ?', $destinationId],
            ]]);
            $savedCredential = $credentials->findOneByParams(['where' => [
                ['id = ?', $credential->id],
                ['parent_type = ?', $ownerType],
                ['parent_id = ?', $ownerId],
            ]]);
            if (!$savedSubmission || !$savedCredential) {
                throw new RuntimeException('Could not verify the credential move.');
            }
            if ($adapter->execute('COMMIT') === false) {
                throw new RuntimeException('Could not commit the credential move.');
            }
        } catch (Throwable $e) {
            $adapter->execute('ROLLBACK');
            throw $e;
        }

        return $savedSubmission;
    }

    private function hasOwner(Record $parent, ?string $type, string $id): bool
    {
        if (!$parent instanceof ProvidesCredentialOwner || !$type || $id === '') {
            return false;
        }

        $owner = $parent->getCredentialOwner();
        return $owner !== null && $owner->getManager()->getMorphName() === $type
            && (string) $owner->id === $id;
    }
}

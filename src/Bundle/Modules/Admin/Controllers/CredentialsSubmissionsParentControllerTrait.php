<?php

declare(strict_types=1);

namespace Marktic\Credentials\Bundle\Modules\Admin\Controllers;

use Marktic\Credentials\CredentialRequirements\Actions\Find\FindRequirementsByParent;
use Marktic\Credentials\CredentialSubmissions\Actions\Find\FindSubmissionsByParent;
use Marktic\Credentials\Bundle\Modules\Admin\Controllers\Behaviours\HasCredentialsParentSiblingsTrait;
use Marktic\Credentials\Utility\CredentialsModels;

/**
 * Trait CredentialsSubmissionsParentControllerTrait
 * @package Marktic\Credentials\Bundle\Modules\Admin\Controllers
 */
trait CredentialsSubmissionsParentControllerTrait
{
    use AbstractCredentialsControllerTrait;
    use HasCredentialsParentSiblingsTrait;

    protected function populateCredentialsSubmissions($parent): void
    {
        $submissions = FindSubmissionsByParent::for($parent)->fetch();
        $siblings = [];
        foreach ($this->getCredentialsParentSiblings($parent) as $sibling) {
            if ($sibling->getManager()->getMorphName() !== $parent->getManager()->getMorphName()
                || (string) $sibling->id !== (string) $parent->id) {
                $siblings[] = $sibling;
            }
        }

        $credentialsSubmissionsAdd = CredentialsModels::submissions()->compileURL('add', [
            'parent_type' => $parent->getManager()->getMorphName(),
            'parent_id' => $parent->id,
        ]);

        $this->payload()->with([
            'credentialsSubmissions' => $submissions,
            'credentialsSubmissionsAdd' => $credentialsSubmissionsAdd,
            'credentialsParentSiblings' => $siblings,
            'credentialsMoveToken' => $siblings ? $this->credentialsMoveToken() : null,
        ]);
    }

    /**
     */
    protected function populateCredentialsRequirements($parent): void
    {
        $requirements = FindRequirementsByParent::for($parent)->thatIsActive()->fetch();

        $this->payload()->with([
            'credentialsRequirements' => $requirements,
        ]);
    }
}

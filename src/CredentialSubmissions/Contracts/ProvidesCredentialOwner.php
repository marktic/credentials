<?php

declare(strict_types=1);

namespace Marktic\Credentials\CredentialSubmissions\Contracts;

use Nip\Records\AbstractModels\Record;

interface ProvidesCredentialOwner
{
    /** Resolve the external credential owner from the parent's persisted relationship. */
    public function getCredentialOwner(): ?Record;
}

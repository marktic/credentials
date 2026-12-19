<?php

declare(strict_types=1);

namespace Marktic\Credentials\CredentialSubmissions\Actions\Update;

use RuntimeException;

class MoveSubmissionConflict extends RuntimeException
{
    public const CHANGED = 1;
    public const CONFLICT = 2;
}

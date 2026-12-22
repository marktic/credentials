<?php

declare(strict_types=1);

namespace Marktic\Credentials\Tests;

use ErrorException;
use Marktic\Credentials\CredentialSubmissions\Models\CredentialSubmission;
use PHPUnit\Framework\TestCase;

class CredentialSubmissionTest extends TestCase
{
    public function testAuditSettersDoNotCreateDynamicProperties(): void
    {
        $submission = new CredentialSubmission();
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ($severity === E_DEPRECATED) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            return false;
        });

        try {
            $submission->setSubmittedBy(11);
            $submission->setApprovedBy(12);
            $submission->setRejectedBy(13);
        } finally {
            restore_error_handler();
        }

        self::assertSame(11, $submission->submitted_by);
        self::assertSame(12, $submission->approved_by);
        self::assertSame(13, $submission->rejected_by);
        self::assertNotEmpty($submission->approval_date);
        self::assertNotEmpty($submission->rejection_date);
    }
}
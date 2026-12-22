<?php

declare(strict_types=1);

namespace Marktic\Credentials\CredentialSubmissions\Actions\Update {
    class ActionRecorder
    {
        public static ?object $action = null;
    }

    abstract class TestSubmissionAction
    {
        public mixed $subject = null;
        public mixed $moderator = null;
        public bool $executed = false;

        public static function for($subject): static
        {
            $action = new static();
            $action->subject = $subject;
            ActionRecorder::$action = $action;
            return $action;
        }

        public function withModerator($moderator): static
        {
            $this->moderator = $moderator;
            return $this;
        }

        public function execute(): void
        {
            $this->executed = true;
        }
    }

    class ApproveSubmission extends TestSubmissionAction {}
    class RejectSubmission extends TestSubmissionAction {}
}

namespace {
    require_once __DIR__ . '/credential-move.php';

    [$controller] = setup();
    $controller->request->query->set('action', 'approve');
    $controller->request->query->set('item_id', '1');
    $controller->validate();

    $action = \Marktic\Credentials\CredentialSubmissions\Actions\Update\ActionRecorder::$action;
    check($action instanceof \Marktic\Credentials\CredentialSubmissions\Actions\Update\ApproveSubmission, 'The query action must be used instead of the route action.');
    check($action->subject === $controller->item, 'The requested submission must be approved.');
    check($action->moderator === 'reviewer' && $action->executed, 'The approval must be executed with the current moderator.');
    check($controller->redirected === '/submissions/validate', 'Validation must redirect back to the queue.');

    \Marktic\Credentials\CredentialSubmissions\Actions\Update\ActionRecorder::$action = null;
    [$controller] = setup();
    $controller->request->query->set('action', 'reject');
    $controller->request->query->set('item_id', '1');
    $controller->validate();

    $action = \Marktic\Credentials\CredentialSubmissions\Actions\Update\ActionRecorder::$action;
    check($action instanceof \Marktic\Credentials\CredentialSubmissions\Actions\Update\RejectSubmission, 'The reject query action must be executed.');
    check($action->moderator === 'reviewer' && $action->executed, 'The rejection must run with the current moderator.');

    \Marktic\Credentials\CredentialSubmissions\Actions\Update\ActionRecorder::$action = null;
    [$controller] = setup();
    $controller->request->query->set('action', 'unsupported');
    $controller->request->query->set('item_id', '1');
    $controller->validate();

    check(\Marktic\Credentials\CredentialSubmissions\Actions\Update\ActionRecorder::$action === null, 'Unsupported actions must not execute a domain action.');
    check($controller->redirected === '/submissions/validate', 'Unsupported actions must return to the validation queue.');

    echo "Credential validation checks passed.\n";
}
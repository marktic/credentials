<?php

declare(strict_types=1);

namespace Marktic\Credentials\AbstractBase\Actions {
    class BoolPropertyLabel
    {
        public static function html($value) { return $value ? 'YES' : 'NO'; }
    }
}

namespace Marktic\Credentials\Utility {
    class CredentialsModels
    {
        public static function submissions() { return new \ListRepository(); }
        public static function requirements() { return new \ListRepository(); }
    }
}

namespace {
    function translator() { return new class { public function trans($key) { return $key; } }; }

    class ListRepository
    {
        public function getStatuses() { return []; }
        public function getLabel($key) { return $key; }
        public function getMessage($key) { return $key; }
    }
    class Collection implements \IteratorAggregate, \Countable
    {
        public function __construct(private array $items) {}
        public function getIterator(): \Traversable { return new \ArrayIterator($this->items); }
        public function count(): int { return count($this->items); }
        public function has($key): bool { return isset($this->items[$key]); }
        public function get($key) { return $this->items[$key]; }
    }
    class Requirement
    {
        public function __construct(public int $id, private string $name) {}
        public function getName() { return $this->name; }
        public function getURL() { return '/requirement/' . $this->id; }
        public function isMandatory() { return true; }
        public function requiresApproval() { return false; }
    }
    class Submission
    {
        public int $credential_requirement_id;
        public function __construct(private Requirement $requirement)
        {
            $this->credential_requirement_id = $requirement->id;
        }
        public function isSubmitted() { return true; }
        public function getCredentialRequirement() { return $this->requirement; }
        public function getCredentialRecord() { return null; }
        public function getStatus() { return new class { public function getLabelHTML() { return 'PENDING'; } }; }
        public function getURL() { return '/submission'; }
        public function compileURL($action) { return '/submission/' . $action; }
    }
    class Sibling
    {
        public int $id = 2;
        public function getName() { return 'Destination <script>'; }
        public function getManager() { return new class { public function getMorphName() { return 'parent'; } }; }
    }
    class ListView
    {
        public function __construct(
            public Collection $credentialsSubmissions,
            public ?array $credentialsRequirements,
            public array $credentialsParentSiblings = [],
            public ?string $credentialsMoveToken = null,
            public string $credentialsSubmissionsAdd = '/add'
        ) {}
        public function render(): string
        {
            ob_start();
            include __DIR__ . '/../../src/Bundle/Modules/Admin/views/mkt_credentials-submissions/modules/lists/parent.php';
            return ob_get_clean();
        }
        public function Messages() { return new class { public function info($message) { return $message; } }; }
    }
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $current = new Requirement(1, 'Required item');
    $moved = new Requirement(2, 'Moved item');
    $items = new Collection([2 => new Submission($moved)]);
    $html = (new ListView($items, [$current], [new Sibling()], 'token'))->render();
    check(str_contains($html, 'Required item') && str_contains($html, 'Moved item'), 'Both requirements and moved submissions must be visible.');
    check(str_contains($html, '/add?credential_requirement_id=1'), 'Missing requirement must have an add link.');
    check(str_contains($html, 'method="post"') && str_contains($html, 'destination_id'), 'Move form must be rendered.');
    check(str_contains($html, 'Destination &lt;script&gt;'), 'Destination names must be escaped.');

    $html = (new ListView($items, [$moved]))->render();
    check(substr_count($html, 'Moved item') === 1, 'A submitted requirement must appear only once.');

    $html = (new ListView($items, [$current]))->render();
    check(str_contains($html, 'fields.is_mandatory'), 'Mandatory requirements must show a label under the requirement name.');
    check(!str_contains($html, '<th scope="col">fields.is_mandatory'), 'Mandatory label must not create a separate table column.');

    $html = (new ListView($items, null))->render();
    check(str_contains($html, 'Moved item') && !str_contains($html, 'destination_id'), 'Fallback list must work without siblings.');
    $html = (new ListView(new Collection([]), null))->render();
    check(trim($html) === 'dnx', 'Empty list must show its message.');
    echo "Submission list checks passed.\n";
}

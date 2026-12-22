<?php

declare(strict_types=1);

namespace Bytic\Session\Utility {
    class Session
    {
        public static \Bag $bag;
        public static function session(): \Bag { return self::$bag; }
    }
}

namespace ByTIC\Controllers\Behaviors {
    trait HasStatus
    {
        protected function changeSmartPropertyValueUpdate($definitionName, $item, $value) {}
    }
}

namespace Bytic\Actions\Behaviours\HasSubject {
    trait HasSubject
    {
        protected $subject;
        public function getSubject() { return $this->subject; }
        public static function for($subject): static
        {
            $action = new static();
            $action->subject = $subject;
            return $action;
        }
    }
}

namespace Marktic\Credentials\CredentialSubmissions\Actions {
    abstract class AbstractAction {}
}

namespace Nip\Records\AbstractModels {
    class Record {}
}

namespace Symfony\Component\HttpKernel\Exception {
    class HttpException extends \RuntimeException
    {
        public function __construct(int $status, string $message, ?\Throwable $previous = null)
        {
            parent::__construct($message, $status, $previous);
        }
    }
    class MethodNotAllowedHttpException extends \RuntimeException
    {
        public function __construct(array $allowed) { parent::__construct('Method not allowed', 405); }
    }
}

namespace Marktic\Credentials\Utility {
    class CredentialsModels
    {
        public static $submissions;
        public static $credentials;
        public static $requirements;
        public static function submissions() { return self::$submissions; }
        public static function credentials() { return self::$credentials; }
        public static function requirements() { return self::$requirements; }
    }
}

namespace {
    use Marktic\Credentials\Bundle\Modules\Admin\Controllers\CredentialsSubmissionsControllerTrait;
    use Marktic\Credentials\CredentialSubmissions\Actions\Update\MoveSubmission;
    use Marktic\Credentials\CredentialSubmissions\Actions\Update\MoveSubmissionConflict;
    use Marktic\Credentials\Utility\CredentialsModels;

    require __DIR__ . '/../../src/CredentialSubmissions/Actions/Update/MoveSubmissionConflict.php';
    require __DIR__ . '/../../src/CredentialSubmissions/Contracts/ProvidesCredentialOwner.php';
    require __DIR__ . '/../../src/CredentialSubmissions/Actions/Update/MoveSubmission.php';
    require __DIR__ . '/../../src/Bundle/Modules/Admin/Controllers/AbstractCredentialsControllerTrait.php';
    require __DIR__ . '/../../src/Bundle/Modules/Admin/Controllers/Behaviours/HasParentRecordControllerTrait.php';
    require __DIR__ . '/../../src/Bundle/Modules/Admin/Controllers/Behaviours/HasCredentialsParentSiblingsTrait.php';
    require __DIR__ . '/../../src/Bundle/Modules/Admin/Controllers/CredentialsSubmissionsControllerTrait.php';

    function translator() { return new class { public function trans($key) { return $key; } }; }

    class Bag
    {
        public function __construct(public array $values) {}
        public function get($key, $default = null)
        {
            if (is_array($default)) {
                throw new \InvalidArgumentException('Expected a scalar default value.');
            }
            return $this->values[$key] ?? $default;
        }
        public function all(): array { return $this->values; }
        public function set($key, $value) { $this->values[$key] = $value; }
    }
    class Request
    {
        public Bag $request;
        public Bag $query;
        public Bag $attributes;
        public Bag $session;
        public string $method = 'POST';
        public function __construct()
        {
            $this->request = new Bag(['_token' => 'valid', 'destination_type' => 'parent', 'destination_id' => '2']);
            $this->query = new Bag([]);
            $this->attributes = new Bag(['action' => 'validate']);
            $this->session = new Bag(['_credentials_move_nonce' => 'valid']);
        }
        public function get($key, $default = null)
        {
            foreach ([$this->attributes, $this->query, $this->request] as $bag) {
                if (array_key_exists($key, $bag->values)) {
                    return $bag->values[$key];
                }
            }
            return $default;
        }
        public function isMethod($method) { return $this->method === $method; }
        public function getSession() { return $this->session; }
    }
    class ParentRecord extends \Nip\Records\AbstractModels\Record
    {
        public function __construct(public int $id) {}
        public function getManager() { return new class { public function getMorphName() { return 'parent'; } }; }
        public function getURL() { return '/parent/' . $this->id; }
    }
    class Membership extends ParentRecord implements \Marktic\Credentials\CredentialSubmissions\Contracts\ProvidesCredentialOwner
    {
        public function __construct(int $id, public ?ParentRecord $athlete) { parent::__construct($id); }
        public function getCredentialOwner(): ?ParentRecord { return $this->athlete; }
    }
    class Athlete extends ParentRecord
    {
        public function getManager() { return new class { public function getMorphName() { return 'athletes'; } }; }
    }
    class Record
    {
        public ?ParentRecord $source = null;
        public int $parent_id = 1;
        public string $parent_type = 'parent';
        public int $credential_requirement_id = 10;
        public int $credential_credential_id = 20;
        public bool $failUpdate = false;
        public function __construct(public int $id) {}
        public function getParentRecord() { return $this->source ?? new ParentRecord($this->parent_id); }
        public function populateFromParentRecord($parent) { $this->parent_id = $parent->id; }
        public function update() { return !$this->failUpdate; }
    }
    class_alias(Record::class, \Marktic\Credentials\CredentialSubmissions\Models\CredentialSubmission::class);
    class Adapter
    {
        public array $queries = [];
        public function execute($query) { $this->queries[] = $query; return true; }
    }
    class Database
    {
        public Adapter $adapter;
        public function __construct() { $this->adapter = new Adapter(); }
        public function getAdapter() { return $this->adapter; }
    }
    class Repository
    {
        public array $records = [];
        public function __construct(public Database $db, public string $table) {}
        public function getDB() { return $this->db; }
        public function getTable() { return $this->table; }
        public function findOne($id)
        {
            foreach ($this->records as $record) {
                if ((string) $record->id === (string) $id) {
                    return $record;
                }
            }
            return null;
        }
        public function compileURL($action, $params = []) { return '/submissions/' . $action; }
        public function findOneByParams($params)
        {
            foreach ($this->records as $record) {
                foreach ($params['where'] as [$condition, $value]) {
                    [$field, $operator] = explode(' ', $condition);
                    $equal = (string) $record->$field === (string) $value;
                    if (($operator === '=' && !$equal) || ($operator === '!=' && $equal)) {
                        continue 2;
                    }
                }
                return $record;
            }
            return null;
        }
    }
    class Controller
    {
        use CredentialsSubmissionsControllerTrait;

        public Request $request;
        public Record $item;
        public array $siblings;
        public ?string $redirected = null;
        public function getRequest() { return $this->request; }
        public function getUser() { return 'reviewer'; }
        public function getModelFromRequest() { return $this->item; }
        protected function getCredentialsParentSiblings($parent): iterable { return $this->siblings; }
        protected function createAccessDeniedException() { return new \RuntimeException('denied', 403); }
        protected function redirect($url) { $this->redirected = $url; }
    }

    function setup(): array
    {
        $db = new Database();
        CredentialsModels::$submissions = new Repository($db, 'submissions');
        CredentialsModels::$credentials = new Repository($db, 'credentials');
        CredentialsModels::$requirements = new Repository($db, 'requirements');
        $controller = new Controller();
        $controller->request = new Request();
        \Bytic\Session\Utility\Session::$bag = $controller->request->getSession();
        $controller->item = new Record(1);
        $controller->siblings = [new ParentRecord(2)];
        $credential = new Record(20);
        CredentialsModels::$submissions->records = [$controller->item];
        CredentialsModels::$credentials->records = [$credential];
        return [$controller, $credential, $db];
    }
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }
    function expectFailure(Controller $controller, int $code): void
    {
        try {
            $controller->move();
        } catch (\RuntimeException $exception) {
            check($exception->getCode() === $code, 'Unexpected failure: ' . $exception->getMessage());
            return;
        }
        throw new \RuntimeException('Expected move to fail.');
    }

    foreach ([[304487, 304487, true], [304487, 42, false], [42, 304487, false], [42, 42, false]] as [$from, $to, $allowed]) {
        [$controller, $credential, $db] = setup();
        $controller->item->source = new Membership(1, new Athlete($from));
        $controller->siblings = [new Membership(2, new Athlete($to))];
        $credential->parent_type = 'athletes';
        $credential->parent_id = 304487;
        $credential->failUpdate = true;
        if ($allowed) {
            $controller->move();
            check($controller->item->parent_id === 2 && end($db->adapter->queries) === 'COMMIT', 'Submission must move.');
        } else {
            expectFailure($controller, 409);
            check($controller->item->parent_id === 1 && end($db->adapter->queries) === 'ROLLBACK', 'Reject mismatched athletes.');
        }
        check($credential->parent_type === 'athletes' && $credential->parent_id === 304487, 'Preserve athlete ownership.');
    }

    [$controller, $credential, $db] = setup();
    $controller->move();
    check($controller->item->parent_id === 2 && $credential->parent_id === 2, 'Both records must move.');
    check($controller->redirected === '/parent/2' && end($db->adapter->queries) === 'COMMIT', 'Move must commit and redirect.');

    [$controller, $credential, $db] = setup();
    $result = MoveSubmission::for($controller->item)->to(new ParentRecord(2))->execute();
    check($result === $controller->item && $credential->parent_id === 2, 'Action must move and return the submission.');
    check(end($db->adapter->queries) === 'COMMIT', 'Action must commit the move.');

    [$controller, $credential, $db] = setup();
    try {
        MoveSubmission::for($controller->item)->execute();
        throw new \LogicException('Expected a missing destination error.');
    } catch (\RuntimeException $e) {
        check($e->getMessage() === 'A submission and destination are required to move a credential.', 'Action must reject missing destinations.');
        check($db->adapter->queries === [], 'Missing destination must not start a transaction.');
    }

    [$controller, $credential, $db] = setup();
    $changed = clone $controller->item;
    $changed->parent_id = 3;
    CredentialsModels::$submissions->records = [$changed];
    try {
        MoveSubmission::for($controller->item)->to(new ParentRecord(2))->execute();
        throw new \RuntimeException('Expected a changed submission conflict.');
    } catch (MoveSubmissionConflict $e) {
        check($e->getCode() === MoveSubmissionConflict::CHANGED, 'Action must expose the changed conflict.');
        check(end($db->adapter->queries) === 'ROLLBACK', 'Changed submission must roll back.');
    }

    [$controller, $credential, $db] = setup();
    $changed = clone $controller->item;
    $changed->parent_id = 3;
    CredentialsModels::$submissions->records = [$changed];
    try {
        $controller->move();
        throw new \RuntimeException('Expected an HTTP conflict.');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        check($e->getCode() === 409 && $e->getMessage() === 'mkt_credentials-submissions.move.changed', 'Controller must translate changed conflicts.');
    }

    [$controller, $credential, $db] = setup();
    $conflict = new Record(2);
    $conflict->parent_id = 2;
    $conflict->credential_credential_id = 21;
    CredentialsModels::$submissions->records[] = $conflict;
    expectFailure($controller, 409);
    check($credential->parent_id === 1 && end($db->adapter->queries) === 'ROLLBACK', 'Conflict must roll back.');

    [$controller, $credential, $db] = setup();
    $conflict = new Record(2);
    $conflict->parent_id = 2;
    $conflict->credential_credential_id = 21;
    CredentialsModels::$submissions->records[] = $conflict;
    try {
        MoveSubmission::for($controller->item)->to(new ParentRecord(2))->execute();
        throw new \RuntimeException('Expected a destination conflict.');
    } catch (MoveSubmissionConflict $e) {
        check($e->getCode() === MoveSubmissionConflict::CONFLICT, 'Action must expose destination conflicts.');
        check(end($db->adapter->queries) === 'ROLLBACK', 'Destination conflict must roll back.');
    }

    [$controller, $credential, $db] = setup();
    $shared = new Record(3);
    $shared->credential_requirement_id = 11;
    CredentialsModels::$submissions->records[] = $shared;
    expectFailure($controller, 409);
    check($credential->parent_id === 1 && end($db->adapter->queries) === 'ROLLBACK', 'Shared credential must not move.');

    [$controller, $credential, $db] = setup();
    $controller->request->request->set('destination_id', '999');
    expectFailure($controller, 403);
    check($db->adapter->queries === [], 'Unlisted destination must not start a transaction.');

    [$controller, $credential, $db] = setup();
    $controller->request->request->set('_token', 'invalid');
    expectFailure($controller, 403);
    check($db->adapter->queries === [], 'Invalid token must not start a transaction.');

    [$controller, $credential, $db] = setup();
    $controller->request->method = 'GET';
    expectFailure($controller, 405);
    check($db->adapter->queries === [], 'GET must not start a transaction.');

    [$controller, $credential, $db] = setup();
    $credential->parent_id = 3;
    expectFailure($controller, 409);
    check(end($db->adapter->queries) === 'ROLLBACK', 'A credential with a different owner must not move.');

    [$controller, $credential, $db] = setup();
    $credential->failUpdate = true;
    expectFailure($controller, 0);
    check(end($db->adapter->queries) === 'ROLLBACK', 'Failed update must roll back.');

    echo "Credential move checks passed.\n";
}

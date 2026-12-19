# credentials
a repo to save and share user credentials (certifications, medical insurance etc.)

### Moving submissions between parent records

Override `getCredentialsParentSiblings($parent): iterable` in both the admin parent
controller and the admin submissions controller, using the same application logic.
Return parent records that the current user is authorized to move credentials to;
the default is an empty list. The parent controller exposes this list as
`credentialsParentSiblings`. The submission controller checks it again when a move
is requested.

Moves preserve the requirement and status. If the source parent owns the
credential, both records move. For athlete-owned credentials, implement
`Marktic\Credentials\CredentialSubmissions\Contracts\ProvidesCredentialOwner`
on the membership model. If the membership exposes a `getAthlete()` relation,
the implementation can look like this:

```php
public function getCredentialOwner(): ?\Nip\Records\AbstractModels\Record
{
    return $this->getAthlete() ?: null;
}
```

The action moves only the submission when both parents resolve to the stored
credential owner by morph type and ID. Missing or mismatched owners cause a
conflict. Resolve the owner from the membership relationship, never request data.

Both paths reject an existing submission for the destination and requirement
or a credential referenced by another submission.

The three repositories must use the same MySQL connection
and transactional tables, and the move action must not run inside another
transaction. The admin request must have a session for CSRF protection. The
application is responsible for authorizing access to the source as well as each
destination, and for allowing the submission controller's `move` action.
Other callers can use `MoveSubmission::for($submission)->to($destination)->execute()`
after authorizing the move; the action raises `MoveSubmissionConflict` for
changed submissions or conflicting destinations.

### INSPIRATION
* https://github.com/BadgerLabs/passport
* https://github.com/SBC_Digital/passport-credentials

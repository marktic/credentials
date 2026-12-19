# credentials
a repo to save and share user credentials (certifications, medical insurance etc.)

### Moving submissions between parent records

Override `getCredentialsParentSiblings($parent): iterable` in both the admin parent
controller and the admin submissions controller, using the same application logic.
Return parent records that the current user is authorized to move credentials to;
the default is an empty list. The parent controller exposes this list as
`credentialsParentSiblings`. The submission controller checks it again when a move
is requested.

Moves preserve the requirement and status, and update both the submission and its
credential. A move is rejected if the destination already has a submission for
that requirement, if the credential is shared by other submissions, or if its
owner has changed. The three repositories must use the same MySQL connection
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

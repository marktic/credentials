<?php

use Marktic\Credentials\Utility\CredentialsModels;

$items = $this->credentialsSubmissions;
$requirements = $this->credentialsRequirements ?? null;
$siblings = $this->credentialsParentSiblings ?? [];
$moveToken = $this->credentialsMoveToken ?? null;
$submissionsRepository = CredentialsModels::submissions();
$requirementsRepository = CredentialsModels::requirements();
$statuses = $submissionsRepository->getStatuses();
$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$rows = [];
$listedRequirements = [];

if ($requirements !== null && count($requirements) > 0) {
    foreach ($requirements as $requirement) {
        $rows[] = [$requirement, $items->has($requirement->id) ? $items->get($requirement->id) : null];
        $listedRequirements[(string) $requirement->id] = true;
    }
}
foreach ($items as $item) {
    if (!isset($listedRequirements[(string) $item->credential_requirement_id])) {
        $rows[] = [$item->getCredentialRequirement(), $item];
    }
}
?>

<?php if (!$rows): ?>
    <?= $this->Messages()->info($submissionsRepository->getMessage('dnx')); ?>
<?php else: ?>
<div>
    <table class="table table-hover align-middle mb-0">
        <thead>
        <tr>
            <th scope="col"><?= $requirementsRepository->getLabel('title.singular') ?></th>
            <th scope="col"><?= translator()->trans('status') ?></th>
            <th scope="col"><?= translator()->trans('file') ?></th>
            <th scope="col"><?= translator()->trans('mkt_credentials-submissions.list.actions') ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as [$requirement, $submission]):
            $submitted = $submission && $submission->isSubmitted();
            $credential = $submitted ? $submission->getCredentialRecord() : null;
            $file = $credential ? $credential->getFile() : null;
            $baseAddUrl = $this->credentialsSubmissionsAdd ?? '';
            $addUrl = $baseAddUrl && $requirement
                ? $baseAddUrl . (str_contains($baseAddUrl, '?') ? '&' : '?') . http_build_query(['credential_requirement_id' => $requirement->id])
                : '';
        ?>
            <tr>
                <td>
                    <?php if ($requirement): ?>
                        <a href="<?= $escape($requirement->getURL()) ?>" class="record-link fw-semibold">
                            <?= $escape($requirement->getName()) ?>
                        </a>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            <?php if ($requirement->isMandatory()): ?>
                                <span class="badge bg-warning text-dark">
                                    <?= $escape($requirementsRepository->getLabel('fields.is_mandatory')) ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($requirement->requiresApproval()): ?>
                                <span class="badge bg-info text-dark">
                                    <?= $escape($requirementsRepository->getLabel('fields.requires_approval')) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        &mdash;
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($submitted): ?>
                        <?= $submission->getStatus()->getLabelHTML() ?>
                        <?php if (!empty($statuses)): ?>
                            <div class="dropdown d-inline-block ms-1">
                                <button type="button" class="btn btn-xs btn-outline-secondary dropdown-toggle"
                                        data-bs-toggle="dropdown" aria-expanded="false"
                                        aria-label="<?= $escape(translator()->trans('mkt_credentials-submissions.list.change_status')) ?>">
                                    <i class="fas fa-edit" aria-hidden="true"></i>
                                </button>
                                <ul class="dropdown-menu">
                                    <?php foreach ($statuses as $status): ?>
                                        <?php if ($status->getName() !== $submission->getStatus()->getName()): ?>
                                            <li><a class="dropdown-item" href="<?= $escape($submission->getChangeStatusURL(['status' => $status->getName()])) ?>"><?= $escape($status->getLabel()) ?></a></li>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge bg-secondary"><?= translator()->trans('not_submitted') ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($file): ?>
                        <a href="<?= $escape($file->getURL()) ?>" target="_blank" rel="noopener noreferrer">
                            <?= translator()->trans('view_file') ?>
                        </a>
                    <?php else: ?>
                        &mdash;
                    <?php endif; ?>
                </td>
                <td>
                    <div class="d-flex flex-wrap gap-1">
                        <?php if ($submitted): ?>
                            <a href="<?= $escape($submission->getURL()) ?>" class="btn btn-xs btn-outline-primary record-link">
                                <?= translator()->trans('view') ?>
                            </a>
                            <?php if ($siblings && $moveToken): ?>
                                <div class="dropdown">
                                    <button type="button" class="btn btn-xs btn-outline-secondary dropdown-toggle"
                                            data-bs-toggle="dropdown" aria-expanded="false">
                                        <?= translator()->trans('mkt_credentials-submissions.move.button') ?>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <?php foreach ($siblings as $sibling):
                                            $name = method_exists($sibling, 'getName') ? $sibling->getName() : (method_exists($sibling, 'getTitle') ? $sibling->getTitle() : $sibling->id);
                                        ?>
                                            <li>
                                                <form method="post" action="<?= $escape($submission->compileURL('move')) ?>">
                                                    <input type="hidden" name="_token" value="<?= $escape($moveToken) ?>">
                                                    <input type="hidden" name="destination_type" value="<?= $escape($sibling->getManager()->getMorphName()) ?>">
                                                    <input type="hidden" name="destination_id" value="<?= $escape($sibling->id) ?>">
                                                    <button class="dropdown-item" type="submit"
                                                            onclick="return confirm(<?= $escape(json_encode(translator()->trans('mkt_credentials-submissions.move.confirm'))) ?>)">
                                                        <?= $escape($name) ?>
                                                    </button>
                                                </form>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        <?php elseif ($addUrl): ?>
                            <a href="<?= $escape($addUrl) ?>" class="btn btn-xs btn-outline-success record-link">
                                <?= translator()->trans('add') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

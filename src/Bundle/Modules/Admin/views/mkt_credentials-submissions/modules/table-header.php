<?php

use Marktic\Credentials\Utility\CredentialsModels;

$requirementsRepository = CredentialsModels::requirements();
?>
<thead>
<tr>
    <th><?= translator()->trans('parent'); ?></th>
    <th></th>
    <th><?= translator()->trans('status'); ?></th>
    <th><?= $requirementsRepository->getLabel('title.singular'); ?></th>
    <th><?= translator()->trans('file'); ?></th>
</tr>
</thead>
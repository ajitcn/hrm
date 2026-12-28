<?= view('components/record_queue_links', ['links' => $queueLinks ?? [], 'label' => 'Pending requests by type'], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('App\Modules\Approvals\Views\request_filters', ['search' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if (! empty($correctionEditors)): ?>
    <?= view('App\Modules\Attendance\Views\correction_editors', $correctionEditors, ['saveData' => false]) ?>
<?php endif ?>

<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My training')) ?><?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?= view('components/record_queue_links', ['links' => $queueLinks, 'label' => 'Training deadlines'], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php foreach ($assignmentEditors as $record): ?>
    <?= view('App\Modules\Training\Views\assignment_history', ['record' => $record], ['saveData' => false]) ?>
<?php endforeach ?>
<?= $this->endSection() ?>

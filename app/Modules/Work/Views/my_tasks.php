<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My tasks')) ?><?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?= view('components/record_status_tabs', ['tabs' => $quickTabs, 'label' => 'Task status shortcuts'], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?= $this->endSection() ?>

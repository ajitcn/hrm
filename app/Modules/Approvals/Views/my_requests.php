<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My requests')) ?><?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<div class="my-requests-workspace">
    <?= view('components/record_queue_links', ['links' => $statusLinks, 'label' => 'Filter requests by status'], ['saveData' => false]) ?>
    <?= view('App\Modules\Approvals\Views\request_collection', compact('collection', 'search', 'pager'), ['saveData' => false]) ?>
</div>
<?= $this->endSection() ?>

<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Audit log')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Review organization and access changes across the workspace.<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Administration changes',
        'controls' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($events === []): ?>
        <p class="empty-state"><?= $filters === [] ? 'No administration activity to show.' : 'No administration activity matches these filters.' ?></p>
    <?php else: ?>
        <?= $this->include('App\Modules\Platform\Views\events') ?>
    <?php endif ?>
    <?= view('components/pager', compact('page', 'more', 'filters'), ['saveData' => false]) ?>
</section>
<?= $this->endSection() ?>

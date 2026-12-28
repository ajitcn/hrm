<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc($task['title']) ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?php if ($canUpdate): ?>
        <?= view('components/record_action', ['recordAction' => ['label' => 'Update progress', 'href' => '#task-progress', 'editor' => true, 'icon' => 'edit']], ['saveData' => false]) ?>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
    <?= view('App\Modules\Work\Views\task_detail', compact(
        'task', 'history', 'path', 'backPath', 'status', 'statusTone', 'team', 'projects', 'canEdit', 'canCancel', 'canReview', 'canUpdate', 'progressOptions',
    ), ['saveData' => false]) ?>
<?= $this->endSection() ?>

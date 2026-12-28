<?= $this->extend('layout') ?>
<?= $this->section('title') ?><?= $this->renderSection('page_title', true) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="admin-main">
    <div class="workspace-heading">
        <?= view('components/page_intro', [
            'heading' => workspace_text(plain_label($this->renderSection('page_title'))),
            'description' => workspace_text(plain_label($this->renderSection('page_description'))),
        ]) ?>
        <?= $this->renderSection('page_actions') ?>
    </div>
    <?php if ($notice = session()->getFlashdata('admin_notice')): ?>
        <p class="feedback" role="status"><?= esc(workspace_text($notice)) ?></p>
    <?php endif ?>
    <?php if ($error = session()->getFlashdata('admin_error')): ?>
        <p class="feedback error" role="alert"><?= esc(workspace_text($error)) ?></p>
    <?php endif ?>
    <div class="workspace-content<?= $this->renderSection('workspace_class', true) === '' ? '' : ' ' . $this->renderSection('workspace_class') ?>">
        <?= $this->renderSection('workspace') ?>
    </div>
    <template data-toolbar-action-popup>
        <?= view('components/action_popup', [
            'actions' => [], 'actionLabel' => workspace_text('More actions'), 'triggerLabel' => workspace_text('More actions'),
        ], ['saveData' => false]) ?>
    </template>
</div>
<?= $this->endSection() ?>

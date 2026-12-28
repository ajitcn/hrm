<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?php if ($primaryRecordAction !== null): ?>
        <?= view('components/record_action', ['recordAction' => $primaryRecordAction], ['saveData' => false]) ?>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
    <?= view($feature, $featureData, ['saveData' => false]) ?>
<?= $this->endSection() ?>

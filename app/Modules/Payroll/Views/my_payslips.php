<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My payslips')) ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?php if ($taxCertificates): ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'My tax certificates', 'href' => site_url('my-tax-certificates'), 'icon' => 'file', 'quiet' => true,
        ]], ['saveData' => false]) ?>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= $this->endSection() ?>

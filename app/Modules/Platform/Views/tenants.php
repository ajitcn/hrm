<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Tenants')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Set up tenant records for organizations on the platform.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?= view('components/record_action', ['recordAction' => ['label' => 'Add tenant', 'href' => '#tenant-form', 'icon' => 'plus', 'editor' => true]], ['saveData' => false]) ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<section class="card org-records record-panel" aria-label="Tenant directory" data-org-record-list="tenants">
    <?php if ($tenants === []): ?>
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Tenant records']], ['saveData' => false]) ?>
        <p class="empty-state">No tenants yet.</p>
    <?php else: ?>
        <?= view('components/record_filter', ['filter' => ['heading' => 'Tenant records', 'label' => 'Search tenants', 'placeholder' => 'Tenant name']], ['saveData' => false]) ?>
        <ul class="history org-record-items">
            <?php foreach ($tenants as $tenant): ?>
                <li data-org-record="<?= esc($tenant['name'], 'attr') ?>">
                    <strong><?= esc($tenant['name']) ?></strong>
                </li>
            <?php endforeach ?>
        </ul>
        <p class="empty-state" data-org-no-match hidden>No tenants match your search.</p>
    <?php endif ?>
</section>
<section class="card workspace-form org-editor" id="tenant-form" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Add tenant')) ?></h2>
    <?= form_open('admin/organization/tenant', ['class' => 'stack']) ?>
        <label>Tenant name<input name="name" maxlength="120" required></label>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Add tenant')) ?></button>
        </div>
    <?= form_close() ?>
</section>
<?= $this->endSection() ?>

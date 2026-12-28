<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Organization directory')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Manage organizations and their platform access status.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?php if ($tenants !== [] && ! $company): ?>
        <?= view('components/record_action', ['recordAction' => ['label' => 'Add organization', 'href' => '#company-form', 'icon' => 'plus', 'editor' => true]], ['saveData' => false]) ?>
    <?php elseif ($tenants === []): ?>
        <a class="button" href="<?= esc(site_url('admin/tenants'), 'attr') ?>">Set up a tenant</a>
    <?php endif ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?php if ($companies === []): ?>
    <section class="card record-panel"><?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Organization records']], ['saveData' => false]) ?><p class="empty-state">No organizations yet.</p></section>
<?php else: ?>
    <section class="card org-records record-panel" aria-label="Organizations" data-org-record-list="platform-organizations">
        <?= view('components/record_filter', ['filter' => [
            'heading' => 'Organization records', 'label' => 'Search organizations', 'placeholder' => 'Organization or tenant', 'statuses' => ['Active', 'Archived'],
        ]], ['saveData' => false]) ?>
        <ul class="history org-record-items">
            <?php foreach ($companies as $row): ?>
                <li data-org-record="<?= esc($row['name'] . ' ' . $row['tenant_name'], 'attr') ?>" data-org-record-status="<?= $row['archived_at'] ? 'Archived' : 'Active' ?>">
                    <div class="heading-row">
                        <strong><?= esc($row['name']) ?></strong>
                        <span class="badge <?= $row['archived_at'] ? 'badge-neutral' : 'status-active' ?>"><?= $row['archived_at'] ? 'Archived' : 'Active' ?></span>
                    </div>
                    <span><?= esc($row['tenant_name']) ?> · <?= esc($row['timezone']) ?></span>
                    <div class="org-row-actions">
                        <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
        <p class="empty-state" data-org-no-match hidden>No organizations match your search.</p>
    </section>
<?php endif ?>
<?php foreach ($companies as $row): ?>
    <section class="card org-editor" id="<?= esc($row['statusEditor'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($row['statusLabel'] . ' ' . $row['name']) ?></h2>
        <?= form_open('admin/organization/company/' . $row['id'] . '/archive', ['class' => 'stack'], ['action' => $row['statusAction']]) ?>
            <p><?= $row['statusAction'] === 'restore' ? 'Restore organization access.' : 'Suspend access to this organization while retaining its records.' ?></p>
            <button type="submit"><?= esc('Confirm ' . $row['statusAction']) ?></button>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
<?php if ($tenants !== []): ?>
    <section class="card workspace-form<?= $company ? '' : ' org-editor' ?>" id="company-form"<?= $company ? '' : ' data-record-editor' ?> tabindex="-1">
        <div class="heading-row">
            <h2><?= $company ? 'Edit organization' : 'Add organization' ?></h2>
            <?php if ($company): ?>
                <a class="button quiet action-button" href="<?= esc(site_url('admin/organization'), 'attr') ?>"><?= esc(workspace_text('Cancel')) ?></a>
            <?php endif ?>
        </div>
        <?= form_open('admin/organization/company', ['class' => 'stack'], $company ? ['id' => (string) $company['id']] : []) ?>
            <?php if (! $company): ?>
                <label><?= esc(workspace_text('Tenant')) ?>
                    <select name="tenant_id" required>
                        <?php foreach ($tenants as $tenant): ?>
                            <option value="<?= esc($tenant['id'], 'attr') ?>"><?= esc($tenant['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <label>Organization name<input name="name" value="<?= esc($company['name'] ?? '', 'attr') ?>" maxlength="120" required></label>
            <div class="field-pair">
                <label>Country code<input name="country" value="<?= esc($company['country'] ?? 'IN', 'attr') ?>" maxlength="2" required></label>
                <label>Currency code<input name="currency" value="<?= esc($company['currency'] ?? 'INR', 'attr') ?>" maxlength="3" required></label>
            </div>
            <label><?= esc(workspace_text('Time zone')) ?><input name="timezone" value="<?= esc($company['timezone'] ?? 'Asia/Kolkata', 'attr') ?>" maxlength="64" required></label>
            <div class="workspace-actions">
                <button type="submit"><?= $company ? 'Save organization' : 'Add organization' ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Organization admins')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Appoint organization admins and manage their access.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?= view('components/record_action', ['recordAction' => $companies === []
        ? ['label' => 'Add organization', 'href' => site_url('admin/organization') . '#company-form', 'icon' => 'plus']
        : ['label' => 'Invite organization admin', 'href' => '#invite-form', 'icon' => 'plus', 'editor' => true],
    ], ['saveData' => false]) ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?php if ($invitationCode !== null): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Invitation code']], ['saveData' => false]) ?>
        <p>Share this one-time code privately with the invited organization admin. It expires in 48 hours.</p>
        <label>Code<input readonly value="<?= esc($invitationCode, 'attr') ?>" spellcheck="false"></label>
        <a href="<?= esc(site_url('invitation'), 'attr') ?>">Open invitation acceptance page</a>
    </section>
<?php endif ?>

<nav class="page-tabs" aria-label="Organization administrator access">
    <a href="<?= esc(site_url($path), 'attr') ?>"<?= $recordView === 'invitations' ? ' aria-current="page"' : '' ?>>Invitations</a>
    <a href="<?= esc(site_url($path) . '?view=grants', 'attr') ?>"<?= $recordView === 'grants' ? ' aria-current="page"' : '' ?>>Access grants</a>
</nav>
<div class="access-directory" id="<?= esc($recordView, 'attr') ?>">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>

<?php if ($companies !== []): ?>
    <section class="card org-editor" id="invite-form" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Invite an organization admin')) ?></h2>
        <?= form_open('admin/access/invite', ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Work email')) ?><input name="email" type="email" maxlength="254" required></label>
            <label><?= esc(workspace_text('Organization')) ?>
                <select name="company_id" required>
                    <option value="">Select organization</option>
                    <?php foreach ($companies as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"><?= esc($item['name']) ?> · #<?= (int) $item['id'] ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions"><button type="submit"><?= esc(workspace_text('Create invitation')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <?= form_open($editor['path'], ['class' => 'stack'], $returnFields) ?>
            <p><strong><?= esc($editor['name']) ?></strong><br><?= esc($editor['organization']) ?></p>
            <p><?= esc($editor['hint']) ?></p>
            <div class="workspace-actions">
                <button type="submit" data-action-tone="danger"><?= esc($editor['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
<?= $this->endSection() ?>

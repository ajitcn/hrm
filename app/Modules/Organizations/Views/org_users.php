<?php if ($invitationCode !== null): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Invitation code']], ['saveData' => false]) ?>
        <p>Share this one-time code privately. It expires in 48 hours.</p>
        <label>Code<input readonly value="<?= esc($invitationCode, 'attr') ?>"></label>
        <a href="<?= esc(site_url('invitation'), 'attr') ?>">Open invitation acceptance page</a>
    </section>
<?php endif ?>

<nav class="page-tabs" aria-label="User access records">
    <a href="<?= esc(site_url($action), 'attr') ?>"<?= $recordView === 'invitations' ? ' aria-current="page"' : '' ?>>Invitations</a>
    <a href="<?= esc(site_url($action) . '?view=grants', 'attr') ?>"<?= $recordView === 'grants' ? ' aria-current="page"' : '' ?>>Access grants</a>
</nav>
<div class="access-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</div>

<section class="card org-editor" id="record-form" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Invite a user')) ?></h2>
    <?= form_open($action, ['class' => 'stack', 'data-user-invitation' => '']) ?>
        <label><?= esc(workspace_text('Work email')) ?><input type="email" name="email" maxlength="254" required></label>
        <label><?= esc(workspace_text('Role')) ?>
            <select name="role" aria-describedby="invite-role-help" required>
                <option value="">Choose a role</option>
                <?php foreach ($inviteRoleGroups as $label => $options): ?>
                    <?php if ($options === []) continue; ?>
                    <optgroup label="<?= esc($label, 'attr') ?>">
                        <?php foreach ($options as $key => $role): ?>
                            <option value="<?= esc($key, 'attr') ?>" data-invite-scope="<?= esc($role['scope'], 'attr') ?>"<?= empty($role['disabled']) ? '' : ' disabled' ?>>
                                <?= esc($role['name']) ?>
                            </option>
                        <?php endforeach ?>
                    </optgroup>
                <?php endforeach ?>
            </select>
        </label>
        <p class="muted field-help" id="invite-role-help">
            <?php if (in_array('roles', $permissions, true)): ?>
                <?php if ($inviteRoleGroups['Custom roles'] === []): ?>
                    <a href="<?= esc(site_url($base . '/roles') . '#new-role', 'attr') ?>">Add a custom role</a> to make it available here.
                <?php else: ?>
                    <a href="<?= esc(site_url($base . '/roles'), 'attr') ?>">Manage custom roles</a>
                <?php endif ?>
            <?php endif ?>
            <?php if ($activeBranches === []): ?>Add an active branch to invite a Branch Manager.<?php endif ?>
        </p>
        <label data-invite-branch><?= esc(workspace_text('Branch')) ?>
            <select name="branch_id">
                <option value="" data-required-label="<?= esc(workspace_text('Choose a branch'), 'attr') ?>"><?= esc(workspace_text('Entire organization')) ?></option>
                <?php foreach ($activeBranches as $id => $name): ?><option value="<?= (int) $id ?>"><?= esc($name) ?></option><?php endforeach ?>
            </select>
        </label>
        <p class="muted field-help" data-invite-scope-help>Branch Managers require a branch. HR can cover one branch or the entire organization. Custom roles apply to the entire organization.</p>
        <p class="muted field-help">For Employee access, invite from <a href="<?= esc(site_url($base . '/employees'), 'attr') ?>">Employees</a>. Platform Super Admins appoint Organization Admins.</p>
        <div class="workspace-actions"><button type="submit"><?= esc(workspace_text('Create invitation')) ?></button></div>
    <?= form_close() ?>
</section>
<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <?= form_open($action, ['class' => 'stack'], [
            'id' => (string) $editor['id'], 'action' => $editor['operation'], 'return_view' => $recordView,
            'return_q' => $filters['q'], 'return_status' => $filters['status'],
        ]) ?>
            <p><strong><?= esc($editor['name']) ?></strong><br><?= esc($editor['role']) ?> · <?= esc($editor['branch']) ?></p>
            <p><?= esc($editor['hint']) ?></p>
            <?php if (! empty($editor['requireReason'])): ?>
                <label>Reason for changing access
                    <textarea name="reason" rows="3" maxlength="500" required></textarea>
                </label>
                <p class="muted">Describe the access change without including confidential case details.</p>
            <?php endif ?>
            <?php if (($editor['otherHrGrants'] ?? 0) > 0): ?>
                <p class="muted">Other active HR grants for this account in this organization: <?= (int) $editor['otherHrGrants'] ?>.</p>
            <?php endif ?>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit" data-action-tone="<?= esc($editor['tone'], 'attr') ?>"><?= esc($editor['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

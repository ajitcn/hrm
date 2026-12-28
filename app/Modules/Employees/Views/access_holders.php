<nav class="page-tabs access-holder-tabs" aria-label="Access grant status">
    <a href="<?= esc($activeUrl, 'attr') ?>"<?= ! $showRevoked ? ' aria-current="page"' : '' ?>>Active</a>
    <a href="<?= esc($revokedUrl, 'attr') ?>"<?= $showRevoked ? ' aria-current="page"' : '' ?>>Revoked</a>
</nav>
<?= view('components/record_queue_links', ['links' => $scopeLinks, 'label' => 'Grant scope'], ['saveData' => false]) ?>

<?php ob_start(); ?>
    <a class="button quiet" href="<?= esc($usersUrl, 'attr') ?>"><?= esc(workspace_text('Users & access')) ?></a>
<?php $navigation = ob_get_clean(); ?>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', compact('activeFilterCount') + ['context' => ''], ['saveData' => false]) ?>
        <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter employee access grants']) ?>
            <?php if ($showRevoked): ?>
                <input type="hidden" name="view" value="revoked">
            <?php endif ?>
            <label>Employee name, number or account email
                <input type="search" name="q" maxlength="120" value="<?= esc($search, 'attr') ?>">
            </label>
            <label>Role
                <select name="role">
                    <option value="">All roles</option>
                    <?php foreach ($roles as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $selectedRole === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Grant scope
                <select name="branch">
                    <option value="">All access scopes</option>
                    <?php foreach ($scopeOptions as $value => $label): ?>
                        <option value="<?= esc((string) $value, 'attr') ?>"<?= $branch === (string) $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?>
                    <a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Clear</a>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?php $filters = ob_get_clean(); ?>
<?= view('components/record_collection', ['collection' => $collection + compact('navigation', 'filters')], ['saveData' => false]) ?>

<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <p class="muted"><?= esc($editor['name']) ?> · <?= esc($editor['role']) ?> · <?= esc($editor['scope']) ?></p>
        <?= form_open($editor['formPath'], ['class' => 'stack'], $editor['fields'] + ['operation' => $editor['operation']]) ?>
            <?php if ($editor['operation'] === 'change_role'): ?>
                <label>New role
                    <select name="new_role" required>
                        <option value="">Choose a role</option>
                        <?php foreach ($editor['options'] as $role => $label): ?>
                            <option value="<?= esc($role, 'attr') ?>"><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php elseif ($editor['operation'] === 'revoke'): ?>
                <p>This grant will end immediately. The employee’s other grants stay active.</p>
            <?php else: ?>
                <p>The employee will regain this role for the listed scope immediately.</p>
            <?php endif ?>
            <?php if ($editor['operation'] === 'restore'): ?>
                <?php if ($editor['employeeAccess']): ?>
                    <p>This Employee grant enables self-service, including Tap In and Tap Out.</p>
                <?php elseif ($editor['caseReview']): ?>
                    <p>This restores confidential case review within the grant scope.</p>
                <?php endif ?>
            <?php elseif ($editor['employeeAccess']): ?>
                <p>Removing this Employee grant may stop the employee from using self-service, including Tap In and Tap Out.</p>
            <?php elseif ($editor['caseReview']): ?>
                <p>Confidential case review granted through this role will end.</p>
            <?php endif ?>
            <label>Reason<textarea name="reason" rows="2" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <?php if ($editor['operation'] === 'revoke'): ?>
                    <button type="submit" data-action-tone="danger">Revoke access</button>
                <?php elseif ($editor['operation'] === 'restore'): ?>
                    <button type="submit" data-action-tone="success">Restore access</button>
                <?php else: ?>
                    <button type="submit">Save role</button>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

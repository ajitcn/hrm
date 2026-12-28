<section class="role-permission-picker" aria-label="Permissions">
    <div class="role-permission-heading">
        <div>
            <h3>Permissions</h3>
            <p>Choose the actions this role can perform. Create and Update include viewing the relevant screen.</p>
        </div>
        <label class="role-permission-search" hidden>
            Find permissions
            <input type="search" data-role-permission-search placeholder="Module or action" autocomplete="off">
        </label>
    </div>
    <div class="role-permission-groups">
        <?php foreach ($form['permissionGroups'] as $group): ?>
            <details class="role-permission-group"<?= $group['expanded'] ? ' open' : '' ?>>
                <summary>
                    <span><?= esc($group['module']) ?></span>
                    <span class="role-permission-count" data-role-permission-count<?= $group['selectedCount'] === 0 ? ' hidden' : '' ?>><?= (int) $group['selectedCount'] ?> selected</span>
                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                </summary>
                <div class="role-permission-options" role="group" aria-label="<?= esc($group['module'], 'attr') ?>">
                    <?php foreach ($group['permissions'] as $permission => $permissionLabel): ?>
                        <label>
                            <input type="checkbox" name="permissions[]" value="<?= esc($permission, 'attr') ?>"<?= in_array($permission, $form['permissions'], true) ? ' checked' : '' ?>>
                            <span><?= esc($permissionLabel) ?></span>
                        </label>
                    <?php endforeach ?>
                </div>
            </details>
        <?php endforeach ?>
    </div>
    <p class="role-permission-empty" data-role-permission-empty role="status" hidden>No permissions match your search.</p>
</section>

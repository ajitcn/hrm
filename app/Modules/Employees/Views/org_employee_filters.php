<?= form_open($action, ['method' => 'get', 'aria-label' => 'Filter employees']) ?>
    <?php if ($filters['q'] !== ''): ?>
        <input type="hidden" name="q" value="<?= esc($filters['q'], 'attr') ?>">
    <?php endif ?>
    <label><?= esc(workspace_text('Employee number')) ?>
        <input type="search" name="employee_number" value="<?= esc($filters['employee_number'], 'attr') ?>" maxlength="40">
    </label>
    <?php foreach ($filterOptions as $key => $options): ?>
        <label><?= esc($key === 'order_by' ? 'Order by' : ucfirst($key)) ?>
            <select name="<?= esc($key, 'attr') ?>">
                <option value=""><?= $key === 'order_by' ? 'Created at · Newest first' : 'Any' ?></option>
                <?php foreach ($options as $value => $label): ?>
                    <option value="<?= esc((string) $value, 'attr') ?>"<?= $filters[$key] === (string) $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endforeach ?>
    <div class="workspace-actions">
        <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
        <?php if ($hasFilters): ?>
            <a class="button quiet" href="<?= esc(site_url($action), 'attr') ?>">Reset</a>
        <?php endif ?>
    </div>
<?= form_close() ?>

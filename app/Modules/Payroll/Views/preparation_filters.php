<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $preparation['filters']['active'], 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($preparation['path'], ['method' => 'get', 'aria-label' => 'Filter payroll preparation'], [
        'view' => $preparation['period']['view'], 'month' => $preparation['period']['month'],
    ]) ?>
        <label><?= $preparation['period']['view'] === 'attendance' ? 'Attendance branch' : 'Home branch' ?>
            <select name="branch">
                <option value=""><?= esc(workspace_text('All authorized branches')) ?></option>
                <?php foreach ($preparation['filters']['branches'] as $branch): ?>
                    <option value="<?= (int) $branch['id'] ?>"<?= (int) $branch['id'] === $preparation['period']['branch'] ? ' selected' : '' ?>>
                        <?= esc($branch['name']) ?><?= $branch['archived_at'] !== null ? ' · Archived' : '' ?>
                    </option>
                <?php endforeach ?>
            </select>
        </label>
        <?php if ($preparation['period']['view'] !== 'attendance'): ?>
            <label><?= esc(workspace_text('Employee')) ?>
                <input type="search" name="q" maxlength="120" placeholder="Name or employee number" value="<?= esc($preparation['filters']['q'], 'attr') ?>">
            </label>
        <?php endif ?>
        <?php if ($preparation['period']['view'] === 'inputs'): ?>
            <label><?= $preparation['employeeInputs'] ? 'Salary & setup status' : 'Input status' ?>
                <select name="status">
                    <option value=""><?= esc(workspace_text('All records')) ?></option>
                    <?php foreach ($preparation['filters']['statuses'] as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $preparation['filters']['status'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($preparation['filters']['active'] > 0): ?>
                <a class="button quiet" href="<?= esc($preparation['filters']['reset'], 'attr') ?>">Reset</a>
            <?php endif ?>
        </div>
    <?= form_close() ?>
</details>

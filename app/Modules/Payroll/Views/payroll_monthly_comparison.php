<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_actions', [
            'actions' => $comparison['sources'],
            'recordName' => 'Payroll comparison',
        ], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $comparison['period'], 'meta' => 'Current run · ' . $comparison['currentState'], 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php if ($comparison['block'] !== null): ?>
        <p class="empty-state"><?= esc($comparison['block']) ?></p>
    <?php else: ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $comparison['counts'], 'tones' => [
            'Payroll joiners' => 'success',
            'Payroll leavers' => 'warning',
            'Continuing employees with pay changes' => 'info',
        ]], ['saveData' => false]) ?>
        <div class="table-wrap" role="region" aria-label="Payroll totals comparison" tabindex="0">
            <table class="payroll-amounts">
                <thead><tr>
                    <th scope="col">Company totals</th>
                    <th scope="col"><?= esc($comparison['previousMonth']) ?></th>
                    <th scope="col"><?= esc($comparison['currentMonth']) ?></th>
                    <th scope="col">Change</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($comparison['totals'] as $amount): ?>
                        <tr>
                            <th scope="row"><?= esc($amount['label']) ?></th>
                            <td data-caption="<?= esc($comparison['previousMonth'], 'attr') ?>"><?= esc($amount['previous']) ?></td>
                            <td data-caption="<?= esc($comparison['currentMonth'], 'attr') ?>"><?= esc($amount['current']) ?></td>
                            <td data-caption="Change"><strong><?= esc($amount['delta']) ?></strong></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <p class="muted">Total deductions include other deductions and employee statutory deductions. Payroll joiners and leavers are employees who appear in only one of the two runs.</p>
    <?php endif ?>
</section>
<?php if ($comparison['block'] === null): ?>
    <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $comparison['activeCount'], 'context' => 'Payroll comparison'], ['saveData' => false]) ?>
            <?= form_open($comparison['path'], ['method' => 'get', 'aria-label' => 'Filter payroll comparison']) ?>
                <label>Employee or branch
                    <input type="search" name="q" maxlength="120" value="<?= esc($comparison['filters']['q'], 'attr') ?>">
                </label>
                <label>Change type
                    <select name="status">
                        <?php foreach ($comparison['options'] as $value => $label): ?>
                            <option value="<?= esc($value, 'attr') ?>"<?= $comparison['filters']['status'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Minimum net change (%)
                    <input type="number" min="1" max="1000" name="variance" value="<?= esc((string) $comparison['filters']['variance'], 'attr') ?>" placeholder="Any change">
                    <small>Increases or decreases for continuing employees with positive prior net pay.</small>
                </label>
                <div class="workspace-actions">
                    <button type="submit">Apply filters</button>
                    <?php if ($comparison['activeCount'] > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url($comparison['path']), 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $comparison['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
    <?= view('components/pager', $comparison['pager'], ['saveData' => false]) ?>
<?php endif ?>

<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_cell', ['recordCell' => $entry['state']], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Run summary', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $entry['totals'], 'tones' => [
        'Net pay' => 'success', 'Gross earnings' => 'info', 'Other deductions' => 'warning',
        'Employee statutory deductions' => 'warning',
    ]], ['saveData' => false]) ?>
    <?php if ($entry['deliveryActions'] !== []): ?>
        <div class="payroll-run-delivery">
            <h3>Pay and publish</h3>
            <div class="workspace-actions">
                <?= view('components/record_action', ['recordAction' => $entry['deliveryActions'][0]], ['saveData' => false]) ?>
                <?php if (count($entry['deliveryActions']) > 1): ?>
                    <?= view('components/action_popup', [
                        'actions' => array_slice($entry['deliveryActions'], 1),
                        'actionLabel' => 'More delivery actions', 'triggerLabel' => 'More delivery actions',
                    ], ['saveData' => false]) ?>
                <?php endif ?>
            </div>
        </div>
    <?php endif ?>
    <details>
        <summary>Sources and decisions</summary>
        <dl class="attendance-dashboard-facts">
            <?php foreach ($entry['facts'] as $label => $value): ?>
                <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
            <?php endforeach ?>
        </dl>
    </details>
</section>
<?php if ($entry['costs'] !== null): ?>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $entry['costs']], ['saveData' => false]) ?>
<?php endif ?>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $entry['search'] === '' ? 0 : 1, 'context' => ''], ['saveData' => false]) ?>
        <?= form_open($entry['path'], ['method' => 'get', 'aria-label' => 'Filter payroll employees']) ?>
            <label>Search by name, employee number or branch
                <input type="search" name="q" maxlength="120" value="<?= esc($entry['search'], 'attr') ?>">
            </label>
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($entry['search'] !== ''): ?><a class="button quiet" href="<?= esc(site_url($entry['path']), 'attr') ?>">Reset</a><?php endif ?>
        <?= form_close() ?>
    </details>
<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $entry['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?= view('components/pager', $entry['pager'], ['saveData' => false]) ?>
<?php foreach ($entry['editors'] as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <?= form_open($entry['path'], ['class' => 'stack', 'autocomplete' => 'off'], ['action' => $editor['action']]) ?>
            <p><?= esc($entry['title']) ?> · Net payroll <?= esc($entry['totals']['Net pay']) ?></p>
            <?php if ($editor['action'] === 'locked'): ?>
                <p>This fixes the amounts and source versions. Later corrections use a linked adjustment.</p>
            <?php elseif ($editor['action'] === 'publish'): ?>
                <p>Employees will be able to open their own generated payslips.</p>
            <?php elseif ($editor['action'] === 'settle'): ?>
                <label><?= esc(workspace_text('Confirmed payment date')) ?><input type="text" data-date-picker="date" name="paid_on" required></label>
                <label><?= esc(workspace_text('Confirmed total')) ?> (<?= esc($org['currency']) ?>)<input name="amount" inputmode="decimal" maxlength="17" required></label>
                <label><?= esc(workspace_text('External reconciliation reference')) ?><input name="reference" maxlength="100" required></label>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" maxlength="250" rows="3" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= esc($editor['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

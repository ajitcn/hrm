<section class="card record-panel payroll-stage-summary">
    <?php ob_start(); ?>
        <?= view('components/record_cell', ['recordCell' => $entry['state']], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Run summary', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $entry['totals'], 'tones' => [
        'Net pay' => 'success', 'Gross earnings' => 'info', 'Other deductions' => 'warning',
        'Employee statutory deductions' => 'warning',
    ]], ['saveData' => false]) ?>
    <?php if ($entry['delivery']): ?>
        <div class="final-delivery-grid">
            <?php foreach ($entry['delivery'] as $task): ?>
                <section id="<?= esc($task['id'], 'attr') ?>" tabindex="-1">
                    <header>
                        <?= view('components/icon', ['icon' => $task['icon']], ['saveData' => false]) ?>
                        <h3><?= esc($task['title']) ?></h3>
                        <?= view('components/record_cell', ['recordCell' => $task['status']], ['saveData' => false]) ?>
                    </header>
                    <p><?= esc($task['note']) ?></p>
                    <?php if ($task['status']['date']): ?>
                        <strong><?= esc($task['status']['date']) ?></strong>
                    <?php elseif ($task['action']): ?>
                        <?= view('components/record_action', ['recordAction' => $task['action']], ['saveData' => false]) ?>
                    <?php endif ?>
                </section>
            <?php endforeach ?>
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
            <div class="final-action-summary">
                <span><?= esc($entry['title']) ?></span>
                <strong>Net payroll · <?= esc($entry['totals']['Net pay']) ?></strong>
            </div>
            <?php if ($editor['action'] === 'locked'): ?>
                <h3>Confirm the whole payroll run</h3>
                <p>Check payable days, earnings and deductions against the approved records. Review changes from the previous month before locking.</p>
                <dl class="attendance-dashboard-facts">
                    <?php foreach ($entry['totals'] as $label => $amount): ?>
                        <div><dt><?= esc($label) ?></dt><dd><?= esc($amount) ?></dd></div>
                    <?php endforeach ?>
                </dl>
                <label class="pay-select-run">
                    <input type="checkbox" name="lock_selection" value="<?= esc($entry['lockSelection'], 'attr') ?>" required>
                    <span>Select all employees (<?= (int) $entry['lockCount'] ?>) · Entire run, including other pages and filtered rows</span>
                </label>
                <p>Locking fixes the amounts and source versions. It does not send payments. Later corrections use a linked adjustment.</p>
            <?php elseif ($editor['action'] === 'publish'): ?>
                <p>Publish to all <?= (int) $entry['lockCount'] ?> employees in this run, including employees hidden by filters. Each employee can open only their own payslip. Payment status stays unchanged.</p>
            <?php elseif ($editor['action'] === 'settle'): ?>
                <strong>Match the bank confirmation to all <?= (int) $entry['lockCount'] ?> employees.</strong>
                <p>Confirm the full amount against your bank record. This records an external payment and does not transfer money or publish payslips.</p>
                <div class="field-pair">
                    <label><?= esc(workspace_text('Confirmed payment date')) ?><input type="text" data-date-picker="date" name="paid_on" data-max="<?= esc($entry['today'], 'attr') ?>" required></label>
                    <label><?= esc(workspace_text('Confirmed total')) ?> (<?= esc($org['currency']) ?>)<input name="amount" inputmode="decimal" maxlength="17" pattern="[0-9]{1,14}([.][0-9]{1,2})?" required></label>
                </div>
                <label><?= esc(workspace_text('External reconciliation reference')) ?><input name="reference" maxlength="100" pattern="[A-Za-z0-9][A-Za-z0-9._\/\-]{0,99}" required>
                    <small>Start with a letter or digit. Use letters, digits, periods, underscores, slashes or hyphens.</small>
                </label>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" maxlength="250" rows="3" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= esc($editor['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

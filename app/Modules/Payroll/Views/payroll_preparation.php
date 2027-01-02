<?php if (empty($periodInGuide) || $preparation['counts'] !== [] || (($preparation['attendanceAvailable'] ?? false) && ! $preparation['period']['branch'])): ?>
<section class="card record-panel payroll-preparation-overview<?= $preparation['employeeInputs'] ? ' salary-overview' : '' ?>">
    <?php if (empty($periodInGuide)): ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $preparation['label'], 'meta' => $preparation['branchLabel'], 'icon' => 'calendar',
            'controls' => view('App\Modules\Payroll\Views\payroll_period_controls', ['preparation' => $preparation], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
    <?php endif ?>
    <div class="pay-review-bar">
        <?php foreach ($preparation['sourceLinks'] ?? [] as $text => $href): ?>
            <a href="<?= esc($href, 'attr') ?>"><?= esc($text) ?></a>
        <?php endforeach ?>
        <?php if ($preparation['periodLinks']): ?>
            <nav aria-label="Browse payroll months">
                <?php foreach ($preparation['periodLinks'] as $link): ?>
                    <a href="<?= esc($link['href'], 'attr') ?>" aria-label="<?= esc($link['label'] . ' · ' . $link['month'], 'attr') ?>"><?= $link['previous'] ? '← ' : '' ?><?= esc($link['month']) ?><?= $link['previous'] ? '' : ' →' ?></a>
                <?php endforeach ?>
            </nav>
        <?php endif ?>
        <?php if ($preparation['employeeInputs']): ?>
            <?= form_open($preparation['path'], ['method' => 'get', 'role' => 'search', 'aria-label' => 'Find employee pay'], $preparation['searchFields']) ?>
                <input name="q" type="search" maxlength="120" aria-label="Employee name or number" placeholder="Name or employee number" value="<?= esc($preparation['filters']['q'], 'attr') ?>">
                <button type="submit" class="quiet">Search</button>
            <?= form_close() ?>
            <?php if ($preparation['review']): ?>
                <a class="pay-review-link" href="<?= esc($preparation['review']['href'], 'attr') ?>">Needs review · <?= (int) $preparation['review']['count'] ?></a>
            <?php endif ?>
        <?php endif ?>
    </div>
    <?php if ($preparation['counts'] !== []): ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', [
            'metrics' => $preparation['counts'], 'links' => $preparation['metricLinks'], 'tones' => $preparation['metricTones'],
            'selectedMetric' => $preparation['selectedMetric'] ?? null,
        ], ['saveData' => false]) ?>
    <?php elseif (($preparation['attendanceAvailable'] ?? false) && ! $preparation['period']['branch']): ?>
        <p class="muted payroll-period-note">Branches become ready automatically after local month-end. Resolve outstanding exceptions first. Reopened reviews remain on hold.</p>
    <?php endif ?>
</section>
<?php endif ?>

<?php if ($preparation['employeeInputs']): ?>
    <aside class="pay-amount-context">
        <strong><?= esc($preparation['amountBasis']) ?></strong>
        <span><?= esc($preparation['amountHint']) ?></span>
        <details>
            <summary>How to update pay</summary>
            <p>Open an employee’s name for history. Use the row menu to correct an existing structure or add a revision for a later month. For unlinked employees, use Starting salary.</p>
            <p>Record a bonus or one-time deduction under payroll inputs. Recalculate an open draft after changes. Locked payroll stays unchanged.</p>
        </details>
    </aside>
    <dialog class="org-editor-drawer" data-pay-editor aria-labelledby="pay-editor-title">
        <header><h2 id="pay-editor-title">Employee pay</h2><button type="button" class="quiet action-button">Close</button></header>
        <section class="card org-editor" aria-live="polite"></section>
    </dialog>
<?php endif ?>
<div id="payroll-preparation-records" class="payroll-preparation-records<?= $preparation['employeeInputs'] ? ' salary-records' : '' ?>" data-month-sheet>
    <?php if (isset($preparation['warnings'])): ?>
        <p class="muted">Unpaid days include the leave and absence columns. Saved figures stay unchanged when current records are edited.</p>
    <?php endif ?>
    <?php if (! empty($preparation['chips'])): ?>
        <nav class="salary-active-filters" aria-label="Applied payroll filters">
            <?php foreach ($preparation['chips'] as $chip): ?>
                <a href="<?= esc($chip['href'], 'attr') ?>" aria-label="Remove filter <?= esc($chip['text'], 'attr') ?>"><?= esc($chip['text']) ?> ×</a>
            <?php endforeach ?>
            <a href="<?= esc($preparation['filters']['reset'], 'attr') ?>">Clear filters</a>
        </nav>
    <?php endif ?>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $preparation['collection'] + [
        'filters' => view('App\Modules\Payroll\Views\preparation_filters', ['preparation' => $preparation], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $preparation['pager'], ['saveData' => false]) ?>
</div>

<?php if (! empty($preparation['quickStart'])): ?>
    <section class="card org-editor" id="prepare-month" data-record-editor tabindex="-1">
        <h2><?= esc($preparation['quickStart']['label']) ?> · <?= esc($preparation['label']) ?></h2>
        <?= form_open($preparation['quickStart']['path'], ['class' => 'stack'], $preparation['quickStart']['fields']) ?>
            <p><strong>All branches · <?= (int) $preparation['quickStart']['count'] ?> employee records</strong></p>
            <p>List filters do not limit this run. No pay is locked or sent.</p>
            <?php if ($preparation['quickStart']['ended']): ?>
                <p>Complete attendance records are calculated automatically and sent for independent approval.</p>
                <?= view('App\Modules\Payroll\Views\payroll_leave_treatment') ?>
            <?php else: ?>
                <p>After month-end, check for changed inputs before reviewing payable days.</p>
            <?php endif ?>
            <label>Reason for preparation
                <input name="reason" required maxlength="250" value="Payroll for <?= esc($preparation['label'], 'attr') ?>">
            </label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc($preparation['quickStart']['button']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if (isset($preparation['steps'])): ?>
<section class="card org-editor payroll-preparation-tasks" id="payroll-setup-guide" data-record-editor tabindex="-1">
    <h2>Payroll setup guide</h2>
    <p class="muted"><?= esc($preparation['label']) ?> · <?= esc($preparation['branchLabel']) ?></p>
    <ul>
        <?php foreach ($preparation['steps'] as $step): ?>
            <li>
                <a href="<?= esc($step['href'], 'attr') ?>" data-record-editor-close>
                    <?= view('components/icon', ['icon' => $step['icon']], ['saveData' => false]) ?>
                    <span><strong><?= esc($step['label']) ?></strong><small><?= esc($step['detail']) ?></small></span>
                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                </a>
            </li>
        <?php endforeach ?>
    </ul>
    <?php if (isset($preparation['oneTime'])): ?>
        <h3>One-time inputs for this selection</h3>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $preparation['oneTime'], 'tones' => [
            'Awaiting review' => 'warning', 'Approved' => 'success',
        ]], ['saveData' => false]) ?>
    <?php endif ?>
</section>
<?php endif ?>

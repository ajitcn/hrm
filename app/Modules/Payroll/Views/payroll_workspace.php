<section class="card record-panel payroll-hub<?= isset($panel['status']) ? ' payroll-overview' : ' pay-settings' ?>">
    <?php ob_start(); ?>
        <?= form_open($path, ['method' => 'get', 'class' => 'payroll-period-form']) ?>
            <label><span>Payroll month</span>
                <input name="month" type="text" data-date-picker="month" value="<?= esc($panel['month'], 'attr') ?>" required>
            </label>
            <button class="quiet" type="submit">Apply month</button>
        <?= form_close() ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $panel['heading'], 'controls' => ob_get_clean(),
    ] + (isset($panel['status']) ? ['icon' => 'calendar', 'meta' => 'Monthly payroll overview'] : [])], ['saveData' => false]) ?>
    <?php if (isset($panel['defaults'])): ?>
        <?= view('App\Modules\Payroll\Views\payroll_defaults', ['defaults' => $panel['defaults']], ['saveData' => false]) ?>
        <?= view('App\Modules\Payroll\Views\applicability_editor', ['editor' => $panel['defaults']], ['saveData' => false]) ?>
    <?php endif ?>
    <?php if (isset($panel['status'])): ?>
    <div class="payroll-run-guide">
    <ol aria-label="Payroll stages">
        <?php foreach ($panel['phases'] as $phase): ?>
            <li<?= $phase['current'] ? ' aria-current="step"' : '' ?>>
                <span><?= (int) $phase['number'] ?></span><?= esc($phase['title']) ?>
            </li>
        <?php endforeach ?>
    </ol>
    <div class="pay-next">
        <div><strong><?= esc($panel['status']) ?></strong>
            <span><?= esc($panel['detail']) ?></span>
        </div>
        <?= view('components/record_action', ['recordAction' => $panel['primary']], ['saveData' => false]) ?>
    </div>
    </div>
    <p class="pay-metric-guide">Select a count to open the salary records. Needs review includes employees with missing salaries.</p>
    <?php endif ?>
    <?= view('App\Modules\Payroll\Views\payroll_metrics', [
        'metrics' => $panel['metrics'], 'links' => $panel['links'] ?? [],
        'metricIcons' => ['Employee records' => 'people', 'Salary missing' => 'deduction', 'Needs review' => 'audit', 'With approved plans' => 'file'],
        'tones' => ['Employee records' => 'info', 'Salary missing' => 'danger', 'Needs review' => 'warning', 'With approved plans' => 'success'],
    ], ['saveData' => false]) ?>
    <?php if (isset($panel['checklist'])): ?>
        <section class="month-review">
            <h3>Monthly checklist · <?= esc($panel['heading']) ?></h3>
            <?php if (isset($panel['saved'])): ?>
                <p><?= esc($panel['saved']['runStatus']) ?> · Calculated rows only · Recalculate open drafts after changes</p>
                <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $panel['saved']['totals']], ['saveData' => false]) ?>
            <?php elseif (! empty($panel['unavailable'])): ?>
                <p role="alert">Saved amounts could not be verified. Reopen the calculation before continuing.</p>
            <?php endif ?>
            <ol class="month-steps">
            <?php foreach ($panel['checklist'] as $step): ?>
                <li>
                    <?php if ($step['href']): ?>
                        <a href="<?= esc($step['href'], 'attr') ?>"<?= $step['suggested'] ? ' aria-current="step"' : '' ?>>
                            <strong><?= esc($step['label']) ?></strong><small><?= esc($step['status']) ?> →</small>
                        </a>
                    <?php else: ?>
                        <span><strong><?= esc($step['label']) ?></strong><small><?= esc($step['status']) ?></small></span>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
            </ol>
            <?php if (! empty($panel['pendingWork'])): ?>
                <div class="pay-review-bar">
                    <?php foreach ($panel['pendingWork'] as $label => $count): ?>
                        <span><?= esc($label) ?> · <strong><?= (int) $count ?></strong></span>
                    <?php endforeach ?>
                    <a href="<?= esc($panel['attendanceUrl'], 'attr') ?>">Attendance grid</a>
                    <a href="<?= esc($panel['leaveUrl'], 'attr') ?>">Leave calendar</a>
                </div>
                <small>Company-wide requests affecting this month. Your personal approval queue may contain fewer requests.</small>
            <?php endif ?>
            <?php if (! empty($panel['saved']['branches'])): ?>
                <details class="month-branches">
                    <summary>Branch breakdown · <?= esc($panel['saved']['currency']) ?></summary>
                    <div class="table-wrap" tabindex="0">
                        <table>
                            <thead><tr><th>Saved branch</th><th>Records</th><th>Gross</th><th>Reimbursements</th><th>Deductions</th>
                                <th><?= esc($panel['saved']['balanceLabel']) ?></th><th>Check</th></tr></thead>
                            <tbody>
                            <?php foreach ($panel['saved']['branches'] as $branch): ?>
                                <tr><th scope="row"><a href="<?= esc($branch['href'], 'attr') ?>"><?= esc($branch['name']) ?></a></th>
                                    <td><?= (int) $branch['employees'] ?></td>
                                    <?php foreach ($branch['amounts'] as $amount): ?><td><?= esc($amount) ?></td><?php endforeach ?>
                                    <td><?= (int) $branch['checks'] ?></td></tr>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                    <small>Check includes rows without a calculation and balances at or below zero.</small>
                </details>
            <?php endif ?>
            <?php if (! empty($panel['inputReview']['open'])): ?>
                <a href="<?= esc($panel['inputReview']['href'], 'attr') ?>">Unapproved one-time inputs · <?= (int) $panel['inputReview']['open'] ?></a>
            <?php endif ?>
            <?php if (! empty($panel['inputReview']['duplicates'])): ?>
                <details class="pay-attention">
                    <summary>Possible duplicate inputs · <?= count($panel['inputReview']['duplicates']) ?> groups</summary>
                    <p>Same employee, category and amount. Check the references before approval. No entries were removed.</p>
                    <?php foreach ($panel['inputReview']['duplicates'] as $group): ?>
                        <p><?php foreach ($group as $item): ?>
                            <a href="<?= esc($item['url'], 'attr') ?>"><?= esc($item['label']) ?></a>
                        <?php endforeach ?></p>
                    <?php endforeach ?>
                </details>
            <?php endif ?>
            <?php if (! empty($panel['saved']['warnings'])): ?>
                <details class="pay-attention"><summary>Saved balances to check · <?= count($panel['saved']['warnings']) ?></summary>
                    <?php foreach ($panel['saved']['warnings'] as $warning): ?><p><?= esc($warning) ?></p><?php endforeach ?>
                </details>
            <?php endif ?>
        </section>
    <?php endif ?>
    <div class="<?= isset($panel['status']) ? 'payroll-shortcuts' : 'settings-shortcuts' ?>">
    <?php foreach ($panel['groups'] as $title => $cards): ?>
    <section>
    <h3 class="pay-tools-title"><?= esc($title) ?></h3>
    <nav class="payroll-hub-links" aria-label="<?= esc($title, 'attr') ?>">
        <?php foreach ($cards as $card): ?>
            <a href="<?= esc($card['href'], 'attr') ?>">
                <?= view('components/icon', ['icon' => $card['icon']], ['saveData' => false]) ?>
                <span><strong><?= esc($card['label']) ?></strong><small><?= esc($card['detail']) ?></small></span>
            </a>
        <?php endforeach ?>
    </nav>
    </section>
    <?php endforeach ?>
    </div>
</section>

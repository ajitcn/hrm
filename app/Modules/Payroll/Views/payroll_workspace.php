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
    <?php endif ?>
    <?= view('App\Modules\Payroll\Views\payroll_metrics', [
        'metrics' => $panel['metrics'], 'links' => $panel['links'] ?? [],
        'metricIcons' => ['Employee records' => 'people', 'Salary missing' => 'deduction', 'Needs review' => 'audit', 'With approved plans' => 'file'],
        'tones' => ['Employee records' => 'info', 'Salary missing' => 'danger', 'Needs review' => 'warning', 'With approved plans' => 'success'],
    ], ['saveData' => false]) ?>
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

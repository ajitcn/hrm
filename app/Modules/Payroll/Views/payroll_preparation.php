<section class="card record-panel payroll-preparation-overview">
    <?php ob_start(); ?>
        <div class="payroll-period-controls">
            <?= form_open($preparation['path'], ['method' => 'get', 'class' => 'payroll-period-form', 'aria-label' => 'Change payroll month'], $preparation['monthFields']) ?>
                <label>Payroll month
                    <input type="text" name="month" data-date-picker="month" value="<?= esc($preparation['period']['month'], 'attr') ?>" required>
                </label>
                <button class="quiet" type="submit">Apply month</button>
            <?= form_close() ?>
            <?= view('components/record_action', ['recordAction' => [
                'label' => 'Setup guide', 'href' => '#payroll-setup-guide', 'icon' => 'list', 'quiet' => true, 'editor' => true,
            ]], ['saveData' => false]) ?>
        </div>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $preparation['label'], 'meta' => $preparation['branchLabel'], 'icon' => 'calendar',
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php if ($preparation['counts'] !== []): ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', [
            'metrics' => $preparation['counts'], 'links' => $preparation['metricLinks'], 'tones' => $preparation['metricTones'],
        ], ['saveData' => false]) ?>
    <?php elseif ($preparation['attendanceAvailable'] ?? false): ?>
        <p class="muted payroll-period-note">Select a branch in Filters to check whether its attendance review needs an update.</p>
    <?php endif ?>
</section>

<div id="payroll-preparation-records" class="payroll-preparation-records">
    <?php ob_start(); ?>
        <?php if (count($preparation['tabs']) > 1): ?>
            <div class="payroll-preparation-view-switch">
                <?= view('components/record_status_tabs', ['tabs' => $preparation['tabs'], 'label' => 'Payroll preparation views'], ['saveData' => false]) ?>
            </div>
        <?php endif ?>
    <?php $viewSwitch = ob_get_clean(); ?>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $preparation['collection'] + [
        'afterToolbar' => $viewSwitch,
        'filters' => view('App\Modules\Payroll\Views\preparation_filters', ['preparation' => $preparation], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $preparation['pager'], ['saveData' => false]) ?>
</div>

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

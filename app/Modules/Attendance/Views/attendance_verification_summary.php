<section class="card record-panel attendance-verification<?= $team ? ' attendance-register-summary' : ' attendance-history-summary' ?>">
    <?php ob_start(); ?>
        <?php if ($team && $monthLinks !== []): ?>
            <?= view('App\Modules\Attendance\Views\attendance_calendar_month_links', ['monthLinks' => $monthLinks], ['saveData' => false]) ?>
        <?php elseif ($monthLinks !== []): ?>
            <nav class="attendance-history-months" aria-label="Attendance summary months">
                <?php foreach ($monthLinks as $index => $link): ?>
                    <a href="<?= esc($link['href'], 'attr') ?>" aria-label="<?= esc($link['label'], 'attr') ?>">
                        <?php if ($index === 0): ?>
                            <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                        <?php endif ?>
                        <?= esc(['Previous', 'This month', 'Next'][$index]) ?>
                        <?php if ($index === 2): ?>
                            <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                        <?php endif ?>
                    </a>
                <?php endforeach ?>
            </nav>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Attendance verification summary', 'meta' => $periodLabel,
        'controls' => trim(ob_get_clean()), 'icon' => $team ? 'audit' : 'calendar',
    ]], ['saveData' => false]) ?>
    <ul class="attendance-verification-metrics">
        <?php foreach ($metrics as $status => $metric): ?>
            <?php if (! empty($metric['secondary'])): ?><?php continue ?><?php endif ?>
            <li data-attendance-tone="<?= esc($metric['tone'], 'attr') ?>" data-attendance-measure="<?= esc($metric['label'], 'attr') ?>">
                <?php if (isset($metric['href'])): ?><a href="<?= esc($metric['href'], 'attr') ?>"<?= $status === $activeStatus ? ' aria-current="true"' : '' ?>><?php endif ?>
                <span><?= esc($metric['label']) ?></span>
                <strong><?= esc((string) $metric['value']) ?></strong>
                <?php if (isset($metric['href'])): ?>
                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                <?php endif ?>
                <?php if (isset($metric['href'])): ?></a><?php endif ?>
            </li>
        <?php endforeach ?>
    </ul>
    <ul class="attendance-verification-signals">
        <?php foreach ($metrics as $status => $metric): ?>
            <?php if (empty($metric['secondary'])): ?><?php continue ?><?php endif ?>
            <li data-attendance-tone="<?= esc($metric['tone'], 'attr') ?>">
                <?php if (isset($metric['href'])): ?><a href="<?= esc($metric['href'], 'attr') ?>"<?= $status === $activeStatus ? ' aria-current="true"' : '' ?>><?php endif ?>
                <span><?= esc($metric['label']) ?></span>
                <strong><?= esc((string) $metric['value']) ?></strong>
                <?php if (isset($metric['href'])): ?></a><?php endif ?>
            </li>
        <?php endforeach ?>
    </ul>
    <?php if ($reasons !== []): ?>
        <dl class="attendance-verification-reasons">
            <?php foreach ($reasons as $reason => $count): ?>
                <div><dt><?= esc($reason) ?></dt><dd><?= (int) $count ?></dd></div>
            <?php endforeach ?>
        </dl>
    <?php endif ?>
    <div class="attendance-verification-footer">
        <p class="muted"><?= $team
            ? 'Select a count to filter records. Totals cover the full date range and selection.'
            : 'Select a linked count to filter daily attendance. Totals cover the full date range.' ?></p>
        <div class="workspace-actions">
            <?= view('components/record_actions', [
                'actions' => $verificationLinks, 'recordName' => 'attendance verification',
            ], ['saveData' => false]) ?>
        </div>
    </div>
</section>

<section class="card record-panel self-dashboard-leave" aria-labelledby="leave-heading">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $balances['heading'], 'headingId' => 'leave-heading', 'icon' => 'calendar',
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'My Leave', 'href' => site_url('my-leave') . '?year=' . $balances['year'],
            'icon' => 'arrow', 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($balances['rows'] === []): ?>
        <p class="empty-state">No leave balances are available.</p>
    <?php else: ?>
        <dl class="self-dashboard-metrics attendance-leave-totals">
            <?php foreach ($balances['totals'] as $metric): ?>
                <div data-leave-tone="<?= esc($metric['tone'], 'attr') ?>">
                    <dt><?= esc($metric['label']) ?></dt>
                    <dd><?= esc($metric['value']) ?></dd>
                </div>
            <?php endforeach ?>
        </dl>
    <?php endif ?>
    <div class="attendance-leave-updates">
        <div>
            <span class="self-dashboard-icon" data-tone="violet">
                <?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?>
            </span>
            <div>
                <span>Next approved leave</span>
                <strong><?= esc($requests['next'] ?? 'No upcoming leave') ?></strong>
            </div>
        </div>
        <div>
            <span class="self-dashboard-icon" data-tone="<?= $requests['pending'] > 0 ? 'amber' : 'blue' ?>">
                <?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?>
            </span>
            <div>
                <span>Leave requests</span>
                <strong><?= $requests['pending'] > 0 ? (int) $requests['pending'] . ' awaiting review' : 'None awaiting review' ?></strong>
            </div>
        </div>
    </div>
    <?php if ($balances['rows'] !== []): ?>
        <details class="attendance-leave-breakdown">
            <summary>
                <span>Balances by leave type</span>
                <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
            </summary>
            <ul>
                <?php foreach ($balances['rows'] as $balance): ?>
                    <li>
                        <h3><?= esc($balance['name']) ?><?php if ($balance['archived']): ?> <span class="badge">Archived</span><?php endif ?></h3>
                        <dl>
                            <?php foreach ($balance['metrics'] as $metric): ?>
                                <div data-leave-tone="<?= esc($metric['tone'] ?? '', 'attr') ?>">
                                    <dt><?= esc($metric['label']) ?></dt>
                                    <dd><?= esc($metric['value']) ?></dd>
                                </div>
                            <?php endforeach ?>
                        </dl>
                    </li>
                <?php endforeach ?>
            </ul>
        </details>
    <?php endif ?>
</section>

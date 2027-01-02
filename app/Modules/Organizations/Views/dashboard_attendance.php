<section class="card record-panel dashboard-attendance" id="branch-attendance" tabindex="-1">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Attendance by branch',
        'meta' => $daily['branchCount'] . ($daily['branchCount'] === 1 ? ' branch' : ' branches') . ' · Local work dates',
        'icon' => 'building',
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'Attendance reports', 'href' => $reports, 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <ul class="dashboard-branch-cards" aria-label="Attendance by branch" tabindex="0">
        <?php foreach ($daily['rows'] as $row): ?>
            <li class="dashboard-branch-card">
                <header>
                    <a href="<?= esc($row['url'], 'attr') ?>"><?= esc($row['name']) ?></a>
                    <time datetime="<?= esc($row['date'], 'attr') ?>"><?= esc(display_date($row['date'])) ?></time>
                </header>
                <?php foreach ($row['measureGroups'] as $group => $measures): ?>
                    <?php if ($group === 'details'): ?>
                        <details class="branch-breakdown">
                            <summary>More details</summary>
                    <?php endif ?>
                    <dl>
                        <?php foreach ($measures as $key => $label): ?>
                            <div data-branch-measure="<?= esc($key, 'attr') ?>">
                                <dt><?= esc($label) ?></dt>
                                <dd>
                                    <?php if ($row['todayTotals'][$key] > 0): ?>
                                        <a href="<?= esc($row['measureLinks'][$key], 'attr') ?>"
                                            aria-label="<?= (int) $row['todayTotals'][$key] ?> · <?= esc($label, 'attr') ?> · <?= esc($row['name'], 'attr') ?>"><?= (int) $row['todayTotals'][$key] ?></a>
                                    <?php else: ?>0<?php endif ?>
                                </dd>
                            </div>
                        <?php endforeach ?>
                    </dl>
                    <?php if ($group === 'details'): ?>
                            <p class="dashboard-branch-footnote">
                                <?php if ($row['leaveCount'] !== null): ?><span><?= (int) $row['leaveCount'] ?> on approved leave</span><?php endif ?>
                                <?php if ($row['followup'] !== null): ?>
                                    <span>Snapshot at <?= esc($row['followup']['at']) ?> · <?= (int) $row['followup']['waiting'] ?> awaiting Tap In</span>
                                <?php else: ?>
                                    <span>No follow-up snapshot yet</span>
                                <?php endif ?>
                            </p>
                        </details>
                    <?php endif ?>
                <?php endforeach ?>
                <a class="dashboard-branch-link" href="<?= esc($row['employeeUrl'], 'attr') ?>"
                    aria-label="View attendance for <?= esc($row['name'], 'attr') ?>">View employees <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?></a>
            </li>
        <?php endforeach ?>
    </ul>
</section>

<section class="card record-panel dashboard-chart" data-series="<?= esc($chart['kind'], 'attr') ?>">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $chart['title'], 'meta' => $chart['range'],
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => $chart['action'], 'href' => $chart['href'], 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <dl class="dashboard-stats">
        <div>
            <dt>Daily average</dt>
            <dd><?= esc($chart['average']) ?>
                <?php if ($chart['change'] !== null): ?>
                    <small title="Change from the previous <?= $chart['days'] ?> days"><?= esc($chart['change']) ?></small>
                <?php endif ?>
            </dd>
        </div>
        <div><dt>Previous average</dt><dd><?= esc($chart['previousAverage']) ?></dd></div>
        <div><dt>Daily peak</dt><dd><?= number_format($chart['peak']) ?></dd></div>
        <div><dt>Days with records</dt><dd><?= $chart['activeDays'] ?><span> / <?= $chart['days'] ?></span></dd></div>
    </dl>
    <div class="dashboard-legend">
        <span><?= esc($chart['unit']) ?></span>
        <span title="<?= esc($chart['priorRange'], 'attr') ?>">Previous <?= $chart['days'] ?> days</span>
    </div>
    <?php if ($chart['total'] === 0 && $chart['previousTotal'] === 0): ?>
        <p class="dashboard-empty">No records in either period.</p>
    <?php else: ?>
        <div class="dashboard-chart-scroll" role="region" aria-label="<?= esc($chart['title'], 'attr') ?>" tabindex="0">
            <div class="dashboard-plot" data-days="<?= (int) $chart['days'] ?>" style="--chart-days: <?= (int) $chart['days'] ?>">
                <ul class="dashboard-ticks" aria-hidden="true">
                    <?php foreach ($chart['ticks'] as $tick): ?><li><?= number_format($tick) ?></li><?php endforeach ?>
                </ul>
                <div class="dashboard-canvas">
                    <?php if ($chart['kind'] === 'attendance'): ?>
                        <svg class="dashboard-lines" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                            <defs>
                                <linearGradient id="tap-in-area" x1="0" x2="0" y1="0" y2="1">
                                    <stop stop-color="currentColor" stop-opacity=".28"/>
                                    <stop offset="1" stop-color="currentColor" stop-opacity=".02"/>
                                </linearGradient>
                            </defs>
                            <polygon points="<?= esc($chart['area']) ?>" fill="url(#tap-in-area)"/>
                            <polyline points="<?= esc($chart['previousPoints']) ?>" fill="none" stroke="var(--prior)" stroke-width="2"
                                stroke-dasharray="5 4" vector-effect="non-scaling-stroke"/>
                            <polyline points="<?= esc($chart['points']) ?>" fill="none" stroke="currentColor" stroke-width="3"
                                stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
                        </svg>
                    <?php endif ?>
                    <ul class="dashboard-columns">
                        <?php foreach ($chart['rows'] as $row): ?>
                            <li>
                                <a class="dashboard-point" href="<?= esc($row['href'], 'attr') ?>"
                                    aria-label="<?= esc($row['label'], 'attr') ?>" style="--height: <?= (float) $row['height'] ?>%">
                                    <?php if ($chart['kind'] === 'leave'): ?>
                                        <span class="dashboard-bar prior" style="--height: <?= (float) $row['previousHeight'] ?>%" aria-hidden="true"></span>
                                    <?php endif ?>
                                    <span class="dashboard-bar" aria-hidden="true"></span>
                                    <span class="dashboard-tip" aria-hidden="true">
                                        <strong><?= esc($row['short']) ?> · <?= number_format($row['value']) ?></strong>
                                        <?= esc($row['previousShort']) ?> · <?= number_format($row['previous']) ?>
                                    </span>
                                </a>
                                <span class="dashboard-date-label" aria-hidden="true"><?= $row['showTick'] ? esc($row['short']) : '' ?></span>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif ?>
    <details class="dashboard-chart-data">
        <summary>View daily counts</summary>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Work date</th><th scope="col">People</th><th scope="col">Prior date</th><th scope="col">People</th></tr></thead>
                <tbody>
                    <?php foreach ($chart['rows'] as $row): ?>
                        <tr>
                            <th scope="row"><a href="<?= esc($row['href'], 'attr') ?>"><?= esc(display_date($row['date'])) ?></a></th>
                            <td><?= number_format($row['value']) ?></td>
                            <td><?= esc($row['previousDate']) ?></td>
                            <td><?= number_format($row['previous']) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </details>
</section>

<section class="card record-panel dashboard-chart" data-series="<?= esc($tone, 'attr') ?>">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $heading, 'meta' => $meta,
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => $action, 'href' => $chart['href'], 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($chart['rows'] === [] || ($tone === 'workforce' && $chart['total'] === 0)): ?>
        <p class="dashboard-empty"><?= esc($empty) ?></p>
    <?php elseif ($tone === 'workforce'): ?>
        <div class="dashboard-distribution">
            <div class="dashboard-donut" style="--segments: <?= esc($chart['segments'], 'attr') ?>">
                <div><strong><?= number_format($chart['total']) ?></strong>Active staff</div>
            </div>
            <ul class="dashboard-departments">
                <?php foreach ($chart['rows'] as $row): ?>
                    <li style="--slice: <?= esc($row['color'], 'attr') ?>">
                        <?php if ($row['href'] !== null): ?>
                            <a href="<?= esc($row['href'], 'attr') ?>"><?= esc($row['name']) ?></a>
                        <?php else: ?>
                            <span><?= esc($row['name']) ?></span>
                        <?php endif ?>
                        <strong><?= number_format($row['count']) ?></strong>
                        <small><?= esc($row['share']) ?></small>
                    </li>
                <?php endforeach ?>
            </ul>
        </div>
    <?php else: ?>
        <div class="dashboard-queue">
            <strong><?= number_format($chart['total']) ?></strong>
            <?= $chart['total'] === 0 ? esc($empty) : 'Pending across all categories' ?>
        </div>
        <ul class="dashboard-breakdown">
            <?php foreach ($chart['rows'] as $row): ?>
                <li>
                    <a href="<?= esc($row['href'], 'attr') ?>">
                        <span><?= esc($row['name']) ?></span>
                        <span class="dashboard-track" aria-hidden="true"><span style="--width: <?= (float) $row['width'] ?>%"></span></span>
                        <strong><?= number_format($row['count']) ?></strong>
                        <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                    </a>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>

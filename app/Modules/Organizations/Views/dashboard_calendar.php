<section class="card record-panel dashboard-calendar" id="overview-calendar" tabindex="-1">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Holidays & events', 'meta' => 'Next 30 days · ' . $calendar['count'] . ' scheduled',
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'Open calendar', 'href' => $calendar['url'], 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($calendar['rows'] === []): ?>
        <p class="dashboard-empty">No holidays or events in the next 30 days.</p>
    <?php else: ?>
        <ul class="dashboard-agenda">
            <?php foreach ($calendar['rows'] as $entry): ?>
                <li>
                    <a href="<?= esc($entry['url'], 'attr') ?>" data-kind="<?= esc($entry['type'], 'attr') ?>">
                        <time datetime="<?= esc($entry['date'], 'attr') ?>">
                            <?= esc($entry['month']) ?><strong><?= esc($entry['day']) ?></strong>
                        </time>
                        <span>
                            <strong><?= esc($entry['name']) ?></strong>
                            <small><?= esc($entry['weekday']) ?> · <?= esc($entry['type']) ?> · <?= esc($entry['scope']) ?></small>
                        </span>
                        <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                    </a>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>

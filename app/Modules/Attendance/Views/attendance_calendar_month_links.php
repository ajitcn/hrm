<nav class="attendance-calendar-month-links" aria-label="Attendance register months">
    <?php foreach ($monthLinks as $index => $link): ?>
        <a class="button quiet" href="<?= esc($link['href'], 'attr') ?>" aria-label="<?= esc($link['label'], 'attr') ?>" title="<?= esc($link['label'], 'attr') ?>">
            <?php if ($index === 1): ?>
                <?= esc($link['label']) ?>
            <?php else: ?>
                <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
            <?php endif ?>
        </a>
    <?php endforeach ?>
</nav>

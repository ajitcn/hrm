<?php if (isset($recordCell['href'])): ?>
    <a class="final-delivery-link" href="<?= esc($recordCell['href'], 'attr') ?>">
        <?= view('components/record_cell', ['recordCell' => $recordCell], ['saveData' => false]) ?>
        <?php if ($recordCell['date'] !== ''): ?><small><?= esc($recordCell['date']) ?></small><?php endif ?>
        <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
    </a>
<?php else: ?>
    <span class="muted"><?= esc($recordCell['badge']) ?></span>
<?php endif ?>

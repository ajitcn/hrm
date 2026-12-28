<nav class="card attendance-leave-navigation" aria-label="<?= esc($label, 'attr') ?>">
    <ul>
        <?php foreach ($links as $link): ?>
            <li>
                <a href="<?= esc($link['href'], 'attr') ?>"<?= $link['current'] ? ' aria-current="page"' : '' ?>>
                    <?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?>
                    <span><?= esc($link['label']) ?></span>
                </a>
            </li>
        <?php endforeach ?>
    </ul>
</nav>

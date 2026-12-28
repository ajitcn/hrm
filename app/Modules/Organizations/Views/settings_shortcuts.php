<nav class="card record-panel organization-settings-shortcuts" aria-label="More organization setup">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'More organization setup', 'icon' => 'settings']], ['saveData' => false]) ?>
    <?php foreach ($sections as $heading => $links): ?>
        <section class="settings-shortcut-group">
            <h3><?= esc($heading) ?></h3>
            <ul>
                <?php foreach ($links as $link): ?>
                    <li>
                        <a href="<?= esc($link['href'], 'attr') ?>">
                            <?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?>
                            <span><?= esc($link['label']) ?></span>
                            <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
    <?php endforeach ?>
</nav>

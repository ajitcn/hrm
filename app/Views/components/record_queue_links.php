<?php if ($links !== []): ?>
    <nav class="record-queue-links" aria-label="<?= esc($label, 'attr') ?>">
        <?php foreach ($links as $link): ?>
            <a href="<?= esc($link['url'], 'attr') ?>"<?= $link['active'] ? ' aria-current="true"' : '' ?>>
                <?= esc($link['label']) ?>
                <?php if (isset($link['tone'])): ?>
                    <span class="badge employee-status-badge" data-status-tone="<?= esc($link['tone'], 'attr') ?>"><?= esc($link['count']) ?></span>
                <?php else: ?>
                    <span class="badge badge-neutral"><?= esc($link['count']) ?></span>
                <?php endif ?>
            </a>
        <?php endforeach ?>
    </nav>
<?php endif ?>

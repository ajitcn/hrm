<nav class="page-tabs helpdesk-status-tabs" aria-label="Helpdesk status">
    <?php foreach ($tabs as $tab): ?>
        <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>>
            <?= esc($tab['label']) ?> <span class="badge badge-neutral"><?= (int) $tab['count'] ?></span>
        </a>
    <?php endforeach ?>
</nav>

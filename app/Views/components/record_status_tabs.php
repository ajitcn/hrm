<nav class="page-tabs attendance-status-tabs" aria-label="<?= esc($label, 'attr') ?>">
    <?php foreach ($tabs as $tab): ?>
        <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?php if (isset($tab['icon'])): ?><?= view('components/icon', ['icon' => $tab['icon']], ['saveData' => false]) ?> <?php endif ?><?= esc($tab['label']) ?><?php if (isset($tab['count'])): ?> <span class="badge badge-neutral"><?= (int) $tab['count'] ?></span><?php endif ?></a>
    <?php endforeach ?>
</nav>

<?php if ($page > 1 || $more): ?>
<?php $pageLink = static fn (int $number): string => '?' . http_build_query(['page' => $number] + ($filters ?? [])); ?>
<nav class="heading-row pager" aria-label="<?= esc(lang('Workspace.pagination'), 'attr') ?>">
    <?php if ($page > 1): ?><a class="button quiet" href="<?= esc($pageLink($page - 1), 'attr') ?>"><?= esc(lang('Workspace.previous')) ?></a><?php endif ?>
    <span><?= esc(lang('Workspace.pageNumber', [$page])) ?></span>
    <?php if ($more): ?><a class="button quiet" href="<?= esc($pageLink($page + 1), 'attr') ?>"><?= esc(lang('Workspace.next')) ?></a><?php endif ?>
</nav>
<?php endif ?>

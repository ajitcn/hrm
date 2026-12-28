<a class="module-link" href="<?= esc($link['url'], 'attr') ?>" title="<?= esc(workspace_text($link['label']), 'attr') ?>"
    aria-label="<?= esc(workspace_text($link['label']), 'attr') ?>"<?= $link['current'] ? ' aria-current="page"' : '' ?>>
    <?php if (empty($submenu)): ?><?= view('components/icon', ['icon' => $link['icon']]) ?><?php endif ?>
    <span><?= esc(workspace_text($link['label'])) ?></span>
</a>

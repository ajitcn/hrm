<details class="org-menu-group<?= $menuGroup['open'] ? ' org-menu-current' : '' ?>"<?= $menuGroup['open'] ? ' open' : '' ?>>
    <summary title="<?= esc(workspace_text($menuGroup['label']), 'attr') ?>" aria-label="<?= esc(workspace_text($menuGroup['label']), 'attr') ?>">
        <?= view('components/icon', ['icon' => $menuGroup['icon']]) ?>
        <span><?= esc(workspace_text($menuGroup['label'])) ?></span>
        <?= view('components/icon', ['icon' => 'chevron']) ?>
    </summary>
    <div class="org-menu-links">
        <?php foreach ($menuGroup['sections'] as $subsection): ?>
            <div class="org-submenu-section"<?= $subsection['heading'] !== '' ? ' role="group" aria-label="' . esc(workspace_text($subsection['heading']), 'attr') . '"' : '' ?>>
                <?php if ($subsection['heading'] !== ''): ?>
                    <span class="org-submenu-label">
                        <?php if ($subsection['icon'] !== null): ?>
                            <?= view('components/icon', ['icon' => $subsection['icon']]) ?>
                        <?php endif ?>
                        <span><?= esc(workspace_text($subsection['heading'])) ?></span>
                    </span>
                <?php endif ?>
                <?php foreach ($subsection['links'] as $link): ?>
                    <?= view('components/navigation_link', compact('link') + ['submenu' => true], ['saveData' => false]) ?>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
    </div>
</details>

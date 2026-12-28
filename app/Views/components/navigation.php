<div class="workspace-nav">
    <?php if (isset($organization)): ?>
        <a class="module-link org-picker" href="<?= esc(site_url('organization'), 'attr') ?>" title="Switch organization"
            aria-label="<?= esc('Switch organization. Current organization: ' . $organization, 'attr') ?>">
            <?= view('components/icon', ['icon' => 'building']) ?>
            <span><strong><?= esc($organization) ?></strong><small>Switch organization</small></span>
            <?= view('components/icon', ['icon' => 'arrow']) ?>
        </a>
    <?php endif ?>

    <?php foreach ($topLinks ?? [] as $link): ?>
        <?= view('components/navigation_link', compact('link'), ['saveData' => false]) ?>
    <?php endforeach ?>

    <?php foreach ($sections as $menuSection): ?>
        <div class="org-nav-section" role="group" aria-label="<?= esc(workspace_text($menuSection['label']), 'attr') ?>">
            <span class="org-nav-badge nav-caption">
                <?= view('components/icon', ['icon' => $menuSection['icon']]) ?><span><?= esc(workspace_text($menuSection['label'])) ?></span>
            </span>
            <div class="org-nav-items">
                <?php foreach ($menuSection['links'] as $link): ?>
                    <?= view('components/navigation_link', compact('link'), ['saveData' => false]) ?>
                <?php endforeach ?>
                <?php foreach ($menuSection['groups'] as $menuGroup): ?>
                    <?= view('components/navigation_group', compact('menuGroup'), ['saveData' => false]) ?>
                <?php endforeach ?>
            </div>
        </div>
    <?php endforeach ?>

    <?php foreach ($bottomGroups ?? [] as $menuGroup): ?>
        <?= view('components/navigation_group', compact('menuGroup'), ['saveData' => false]) ?>
    <?php endforeach ?>
</div>

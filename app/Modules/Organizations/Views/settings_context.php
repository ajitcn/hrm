<nav class="settings-context" aria-label="Settings navigation">
    <div class="settings-context-location">
        <?php if ($settingsNavigation['home'] !== null): ?>
            <a href="<?= esc($settingsNavigation['home'], 'attr') ?>">General settings</a>
            <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
        <?php endif ?>
        <span><?= esc($settingsNavigation['category']) ?></span>
    </div>
    <?php if ($settingsNavigation['related'] !== []): ?>
        <?= view('components/action_popup', [
            'actions' => $settingsNavigation['related'], 'actionLabel' => 'Related setup pages', 'triggerLabel' => 'Related setup',
        ], ['saveData' => false]) ?>
    <?php endif ?>
</nav>

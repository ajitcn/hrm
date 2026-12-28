<div class="settings-option-list" data-settings-option-list data-item-label="<?= esc($settingsList['itemLabel'], 'attr') ?>">
    <label data-settings-option-fallback>
        <?= esc($settingsList['label']) ?>
        <textarea name="<?= esc($settingsList['field'], 'attr') ?>" rows="5" maxlength="<?= (int) $settingsList['length'] ?>"><?= esc($settingsList['value']) ?></textarea>
        <small class="muted">Enter one option per line.</small>
    </label>
    <div class="settings-option-editor" data-settings-option-editor hidden>
        <?php if ($settingsList['numeric']): ?><h4><?= esc($settingsList['label']) ?></h4><?php endif ?>
        <p class="muted settings-option-empty" data-settings-option-empty><?= esc($settingsList['emptyLabel']) ?></p>
        <ul class="settings-option-rows" data-settings-option-rows aria-label="<?= esc($settingsList['label'], 'attr') ?>"></ul>
        <button class="button quiet" type="button" data-settings-option-add>
            <?= view('components/icon', ['icon' => 'plus'], ['saveData' => false]) ?>
            <?= esc($settingsList['addLabel']) ?>
        </button>
    </div>
    <template>
        <li>
            <?php if ($settingsList['numeric']): ?>
                <input type="number" min="0" max="168" step="0.01" inputmode="decimal">
            <?php else: ?>
                <input type="text" maxlength="40">
            <?php endif ?>
            <button type="button" class="quiet settings-option-remove" data-settings-option-remove>
                <span aria-hidden="true">×</span>
            </button>
        </li>
    </template>
</div>

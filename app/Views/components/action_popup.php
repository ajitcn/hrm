<details class="action-popup" data-action-popup>
    <summary class="button quiet action-button action-popup-trigger" aria-label="<?= esc($actionLabel, 'attr') ?>" title="<?= esc($actionLabel, 'attr') ?>">
        <?= view('components/icon', ['icon' => 'more'], ['saveData' => false]) ?>
        <?php if (isset($triggerLabel)): ?><span data-action-popup-label><?= esc($triggerLabel) ?></span><?php endif ?>
    </summary>
    <ul class="action-popup-menu">
        <?php foreach ($actions as $action): ?>
            <li><?= view('components/record_action', ['recordAction' => $action, 'popupItem' => true], ['saveData' => false]) ?></li>
        <?php endforeach ?>
    </ul>
</details>

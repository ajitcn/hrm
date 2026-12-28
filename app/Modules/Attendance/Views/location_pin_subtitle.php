<?php if (isset($row['pinEditor'])): ?>
    <small class="record-name-subtitle" data-location-pin-editor="<?= esc($row['pinEditor'], 'attr') ?>"<?= $row['lookupAddress'] ? ' data-location-address-lookup' : '' ?>>
        <?php if ($row['hasSavedAddress']): ?>
            <span data-saved-location-address><?= esc($row['subtitle']) ?></span>
            <span data-location-pin-address hidden></span>
        <?php else: ?>
            <span data-location-pin-address><?= esc($row['subtitle']) ?></span>
        <?php endif ?>
    </small>
<?php elseif (! empty($row['subtitle'])): ?>
    <small class="record-name-subtitle attendance-address-text"><?= esc($row['subtitle']) ?></small>
<?php endif ?>

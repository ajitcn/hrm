<div class="self-work-location-title">
    <span class="self-work-location-icon"><?= view('components/icon', ['icon' => 'pin'], ['saveData' => false]) ?></span>
    <div class="self-work-location-name">
        <strong><?= esc($row['name']) ?></strong>
        <?php if (! empty($row['subtitle'])): ?>
            <small class="record-name-subtitle"><?= esc($row['subtitle']) ?></small>
        <?php endif ?>
    </div>
</div>

<div class="attendance-review-identity">
    <strong><?= esc($row['name']) ?></strong>
    <div>
        <?php if ($row['number'] !== null && $row['number'] !== ''): ?>
            <span class="attendance-review-number"><?= esc($row['number']) ?></span>
        <?php endif ?>
        <span class="attendance-review-branch"><?= esc($row['branch']) ?></span>
    </div>
    <?php if (! empty($row['comparison'])): ?>
        <small class="muted"><?= esc($row['comparison']) ?></small>
    <?php endif ?>
</div>

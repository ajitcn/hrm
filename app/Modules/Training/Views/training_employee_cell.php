<div class="training-employee-cell">
    <span><?= esc($recordCell['name']) ?></span>
    <?php if ($recordCell['number'] !== ''): ?>
        <small class="employee-number"><?= esc($recordCell['number']) ?></small>
    <?php endif ?>
</div>

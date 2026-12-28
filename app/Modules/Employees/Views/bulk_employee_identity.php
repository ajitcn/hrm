<?php if ($row['selectable']): ?>
    <label class="bulk-employee-identity">
        <?php if (empty($card)): ?>
            <input type="checkbox" name="employee_ids[]" form="employee-bulk-preview" value="<?= (int) $row['id'] ?>"<?= $row['selected'] ? ' checked' : '' ?>>
        <?php else: ?>
            <input type="checkbox" data-bulk-card-employee value="<?= (int) $row['id'] ?>"<?= $row['selected'] ? ' checked' : '' ?>>
        <?php endif ?>
        <span>
            <strong><?= esc($row['name']) ?></strong>
            <?php if ($row['subtitle'] !== ''): ?><small class="employee-number"><?= esc($row['subtitle']) ?></small><?php endif ?>
        </span>
    </label>
<?php else: ?>
    <strong><?= esc($row['name']) ?></strong>
    <?php if ($row['subtitle'] !== ''): ?><small class="employee-number"><?= esc($row['subtitle']) ?></small><?php endif ?>
<?php endif ?>

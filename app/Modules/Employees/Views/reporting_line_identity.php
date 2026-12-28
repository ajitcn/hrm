<div class="reporting-line-identity">
    <a class="employee-name-link" href="<?= esc($row['profileUrl'], 'attr') ?>"><?= esc($row['name']) ?></a>
    <?php if ($row['subtitle'] !== ''): ?>
        <small class="employee-number" title="Employee number"><?= esc($row['subtitle']) ?></small>
    <?php endif ?>
</div>

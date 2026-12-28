<div class="employee-identity-text">
    <strong><a class="employee-name-link" href="<?= esc(site_url($detailPath), 'attr') ?>"><?= esc($employee['name']) ?></a></strong>
    <div class="employee-identity-meta">
        <span class="badge employee-designation-badge"><?= esc($designation) ?></span>
        <?php if ($employee['employee_number'] !== ''): ?>
            <span class="employee-meta employee-number" title="Employee number"><?= esc($employee['employee_number']) ?></span>
        <?php endif ?>
    </div>
    <?php if ($employee['email'] !== ''): ?>
        <span class="employee-meta employee-work-email">
            <?php if (! empty($showEmailIcon)): ?>
                <?= view('components/icon', ['icon' => 'mail'], ['saveData' => false]) ?>
            <?php endif ?>
            <span><?= esc($employee['email']) ?></span>
        </span>
    <?php endif ?>
</div>

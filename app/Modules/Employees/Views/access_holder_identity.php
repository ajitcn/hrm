<div class="access-holder-identity">
    <span class="access-holder-avatar"><?= view('components/icon', ['icon' => 'profile'], ['saveData' => false]) ?></span>
    <span class="access-holder-name">
        <a class="employee-name-link" href="<?= esc($row['profileUrl'], 'attr') ?>"><?= esc($row['name']) ?></a>
        <?php if ($row['subtitle'] !== ''): ?>
            <small class="employee-number" title="Employee number"><?= esc($row['subtitle']) ?></small>
        <?php endif ?>
    </span>
</div>

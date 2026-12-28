<div class="employee-cell-stack">
    <span class="badge employee-branch-badge" title="Home branch"><?= esc($branchName) ?></span>
    <span class="badge employee-department-badge"><?= esc($department) ?></span>
    <?php if ($showReportingLine && $manager !== ''): ?>
        <span class="employee-reporting-line">
            <?= view('components/icon', ['icon' => 'people'], ['saveData' => false]) ?>
            <span><?= esc(workspace_text('Reports to')) ?> <strong><?= esc($manager) ?></strong></span>
        </span>
    <?php endif ?>
</div>

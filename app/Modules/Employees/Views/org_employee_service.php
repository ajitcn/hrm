<?php if (empty($compactService) || $serviceLength !== '—' || $startDate !== '' || $employmentType !== ''): ?>
    <div class="employee-cell-stack">
        <?php if (empty($compactService)): ?>
            <span class="employee-cell-heading"><?= esc($serviceLength) ?></span>
        <?php elseif ($serviceLength !== '—'): ?>
            <span class="employee-meta"><?= esc(workspace_text('Service')) ?> <strong><?= esc($serviceLength) ?></strong></span>
        <?php endif ?>
        <?php if ($startDate !== ''): ?>
            <span class="employee-meta">Joined <time datetime="<?= esc($startDate, 'attr') ?>"><?= esc(display_date($startDate)) ?></time></span>
        <?php endif ?>
        <?php if ($employmentType !== ''): ?>
            <span class="employee-meta"><?= esc($employmentType) ?></span>
        <?php endif ?>
    </div>
<?php endif ?>

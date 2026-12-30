<div class="pay-sheet-values">
    <?php if (empty($breakdownOnly)): ?>
        <span>Est. deductions <?= esc($estimate['total']) ?></span>
        <b>Est. net <?= esc($estimate['net']) ?></b>
    <?php endif ?>
    <?php if ($estimate['missing']): ?><small class="salary-rate-warning">Partial estimate · review missing rates</small><?php endif ?>
    <details>
        <summary><?= ! empty($compareSaved) ? 'Current estimate' : 'Deduction breakdown' ?></summary>
        <?php if (! empty($compareSaved)): ?>
            <p>Full-month estimate using current rates, separate from saved payroll.</p>
            <span>Est. deductions <?= esc($estimate['total']) ?></span>
            <b>Est. net <?= esc($estimate['net']) ?></b>
        <?php endif ?>
        <?php if ($estimate['pt'] === null && $estimate['rows'] === []): ?>
            <span>No deduction items available.</span>
        <?php endif ?>
        <dl>
            <?php if ($estimate['pt'] !== null): ?>
                <dt>Professional tax</dt><dd><?= esc($estimate['pt']) ?></dd>
            <?php endif ?>
            <?php foreach ($estimate['rows'] as $item): ?>
                <dt><?= esc($item['label']) ?><?= $item['employer'] ? ' (excluded from net)' : '' ?></dt>
                <dd><?= esc($item['amount'] ?? $item['value']) ?>
                    <?php if ($item['source'] !== '' && $item['amount'] !== null): ?><small><?= esc($item['value']) ?> · <?= esc($item['source']) ?></small><?php endif ?></dd>
            <?php endforeach ?>
        </dl>
    </details>
</div>

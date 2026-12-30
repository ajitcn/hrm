<dl class="payroll-preparation-deductions">
    <?php foreach ($recordCell as $label => $amount): ?>
        <?php if ($label === 'adjustments'): ?>
            <?php foreach ($amount as $entry): ?>
                <div><dt><?= esc($entry['label']) ?></dt><dd><?= esc($entry['amount']) ?></dd></div>
            <?php endforeach ?>
            <?php continue ?>
        <?php endif ?>
        <div data-deduction-tone="<?= $label === 'Approved plans' ? 'success' : 'warning' ?>">
            <dt><?= esc($label) ?></dt>
            <dd><?= esc($amount) ?></dd>
        </div>
    <?php endforeach ?>
</dl>

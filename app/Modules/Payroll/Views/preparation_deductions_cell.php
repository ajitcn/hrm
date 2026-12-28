<?php if ($recordCell === []): ?>
    <span class="muted">—</span>
<?php else: ?>
    <dl class="payroll-preparation-deductions">
        <?php foreach ($recordCell as $label => $amount): ?>
            <div data-deduction-tone="<?= $label === 'Approved plans' ? 'success' : 'warning' ?>">
                <dt><?= esc($label) ?></dt>
                <dd><?= esc($amount) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
<?php endif ?>

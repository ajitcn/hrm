<?php if ($recordCell['amount'] === ''): ?>
    <span class="muted">—</span>
<?php else: ?>
    <span class="payroll-preparation-money">
        <strong><?= esc($recordCell['amount']) ?></strong>
        <small>From <?= esc($recordCell['from']) ?></small>
    </span>
<?php endif ?>

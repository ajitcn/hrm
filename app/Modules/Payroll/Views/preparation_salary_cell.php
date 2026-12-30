<?php if ($recordCell['amount'] === ''): ?>
    <span class="muted">—</span>
<?php else: ?>
    <span class="payroll-preparation-money">
        <strong><?= esc($recordCell['amount']) ?></strong>
        <small>From <?= esc($recordCell['from']) ?></small>
    </span>
    <?php if (isset($recordCell['saved']) && empty($recordCell['directory'])): ?>
        <div class="pay-sheet-values">
            <strong><?= esc($recordCell['saved']['state']) ?></strong>
            <small><?= esc($recordCell['saved']['days']) ?> payable days · Gross <?= esc($recordCell['saved']['gross']) ?></small>
            <small>Reimbursed <?= esc($recordCell['saved']['reimbursements']) ?></small>
        </div>
    <?php endif ?>
    <?php if (! empty($recordCell['parts'])): ?>
        <details class="salary-parts">
            <summary>Components</summary>
            <?php foreach ($recordCell['parts'] as $label => $amount): ?>
                <span class="salary-component"><?= esc($label) ?><b><?= esc($amount) ?></b></span>
            <?php endforeach ?>
        </details>
    <?php endif ?>
<?php endif ?>

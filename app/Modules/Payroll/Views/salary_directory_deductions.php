<span class="salary-deduction-total"><?= esc($recordCell['amount'] ?? '—') ?></span>
<?php if (isset($recordCell['estimate'])): ?>
    <?= view('App\Modules\Payroll\Views\monthly_estimate', [
        'estimate' => $recordCell['estimate'],
        'breakdownOnly' => true,
        'compareSaved' => $recordCell['savedRun'],
    ], ['saveData' => false]) ?>
<?php endif ?>
<?php if (! empty($recordCell['entries'])): ?>
    <?= view('App\Modules\Payroll\Views\preparation_deductions_cell', [
        'recordCell' => $recordCell['entries'],
    ], ['saveData' => false]) ?>
<?php endif ?>

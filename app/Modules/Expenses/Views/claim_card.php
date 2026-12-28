<li class="expense-claim-card" data-org-record>
    <div class="expense-card-heading">
        <?= view('App\Modules\Expenses\Views\claim_identity', ['row' => $row], ['saveData' => false]) ?>
        <?= view('components/record_cell', ['recordCell' => $row['badge']], ['saveData' => false]) ?>
    </div>
    <div class="expense-card-footer">
        <?= view('App\Modules\Expenses\Views\claim_employee', ['recordCell' => $row], ['saveData' => false]) ?>
        <span class="expense-card-amount"><small>Claim total</small><strong><?= esc($row['amount']) ?></strong></span>
    </div>
</li>

<li class="expense-item-card" data-org-record>
    <div class="expense-card-heading">
        <strong><?= esc($row['description']) ?></strong>
        <strong><?= esc($row['amount']) ?></strong>
    </div>
    <dl class="expense-item-facts">
        <div><dt>Expense date</dt><dd><?= esc($row['spentOn']) ?></dd></div>
        <div><dt>Category</dt><dd><?= esc($row['category']) ?></dd></div>
    </dl>
    <?php if ($row['receiptStatus'] !== null || $row['actions'] !== []): ?>
        <div class="expense-card-footer">
            <?php if ($row['receiptStatus'] !== null): ?>
                <?= view('components/record_cell', ['recordCell' => $row['receiptStatus']], ['saveData' => false]) ?>
            <?php endif ?>
            <div class="record-actions">
                <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['description']], ['saveData' => false]) ?>
            </div>
        </div>
    <?php endif ?>
</li>

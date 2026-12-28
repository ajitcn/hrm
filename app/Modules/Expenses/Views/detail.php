<div class="expense-detail-top">
    <a class="button quiet action-button" href="<?= esc($backUrl, 'attr') ?>">Back to claims</a>
    <div class="expense-detail-status">
        <span><?= esc($reference) ?></span>
        <?= view('components/record_cell', ['recordCell' => $status], ['saveData' => false]) ?>
    </div>
</div>
<section class="card record-panel expense-detail-summary">
    <?php ob_start(); ?>
        <?php if ($org === null): ?>
            <?= view('components/record_actions', ['actions' => $secondaryRecordActions, 'recordName' => $claim['title']], ['saveData' => false]) ?>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Claim details', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <div class="expense-summary-total"><dt>Claim total</dt><dd><?= esc($total) ?></dd></div>
        <div><dt>Expense items</dt><dd><?= (int) $itemCount ?></dd></div>
        <?php if ($receiptCount !== null): ?><div><dt>Receipts attached</dt><dd><?= (int) $receiptCount ?></dd></div><?php endif ?>
        <?php foreach ($facts as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
</section>
<div class="expense-detail-body">
    <?= view('components/record_collection', ['collection' => $itemCollection], ['saveData' => false]) ?>
    <section class="card record-panel expense-history">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Claim history', 'meta' => 'Latest first']], ['saveData' => false]) ?>
        <ol class="history">
            <?php foreach ($history as $event): ?>
                <li>
                    <strong><?= esc($event['label']) ?></strong>
                    <time datetime="<?= esc($event['iso'], 'attr') ?>"><?= esc($event['date']) ?></time>
                    <?php if ($event['reason'] !== ''): ?><p><?= esc($event['reason']) ?></p><?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
    </section>
</div>
<?php if ($controls['canAdd']): ?>
    <section class="card org-editor" id="expense-item" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Add expense item')) ?></h2>
        <?= form_open_multipart($path, ['class' => 'stack'], ['revision' => (string) $claim['revision'], 'action' => 'add_item']) ?>
            <label><?= esc(workspace_text('Description')) ?><input name="description" minlength="3" maxlength="120" required></label>
            <div class="field-pair">
                <label><?= esc(workspace_text('Expense date')) ?><input type="text" data-date-picker="date" name="spent_on"
                    data-min="1000-01-01" data-max="<?= esc($today, 'attr') ?>" required></label>
                <label>Amount (<?= esc($claim['currency']) ?>)<input name="amount" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
            </div>
            <label><?= esc(workspace_text('Category')) ?><select name="category">
                <?php foreach ($categories as $code => $label): ?><option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <label><?= esc(workspace_text('Receipt')) ?> <small>(PDF, JPEG or PNG, up to 2 MB)</small><input type="file" name="receipt" accept="application/pdf,image/jpeg,image/png"></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Save item')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($controls['canRemove']): ?>
    <?php foreach ($rows as $row): ?>
        <section class="card org-editor" id="expense-remove-<?= $row['id'] ?>" data-record-editor tabindex="-1">
            <h2>Remove expense item</h2>
            <p><?= esc($row['description'] . ' · ' . $row['amount']) ?></p>
            <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $claim['revision'], 'action' => 'remove_item', 'item_id' => (string) $row['id']]) ?>
                <div class="workspace-actions">
                    <button class="quiet" type="button" data-record-editor-close>Keep item</button>
                    <button type="submit">Remove item</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>
<?php endif ?>
<?php if ($transitions !== []): ?>
    <section class="card org-editor" id="expense-decision" data-record-editor tabindex="-1">
        <h2><?= esc($singleDecision === null ? ($org === null ? 'Update claim' : 'Review claim') : $transitions[$singleDecision]) ?></h2>
        <div class="expense-review-context">
            <strong><?= esc($reference . ' · ' . $total) ?></strong>
            <span><?= (int) $itemCount ?> <?= $itemCount === 1 ? 'item' : 'items' ?><?php if ($receiptCount !== null): ?> · <?= (int) $receiptCount ?> <?= $receiptCount === 1 ? 'receipt' : 'receipts' ?><?php endif ?></span>
        </div>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $claim['revision']]) ?>
            <?php if ($singleDecision === null): ?>
                <label><?= esc(workspace_text('Action')) ?><select name="action" required>
                    <option value="">Choose a decision</option>
                    <?php foreach ($transitions as $code => $label): ?><option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
                </select></label>
            <?php else: ?>
                <input type="hidden" name="action" value="<?= esc($singleDecision, 'attr') ?>">
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?>
                <?php if ($singleDecision === null && ! $requiresDecisionReason): ?><small>(required when withdrawing a claim)</small><?php endif ?>
                <textarea name="reason" rows="3" maxlength="120" <?= $requiresDecisionReason ? 'minlength="3" required' : '' ?>></textarea>
            </label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc($singleDecision === null ? ($org === null ? 'Save update' : 'Save decision') : $transitions[$singleDecision]) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($controls['canPay']): ?>
    <section class="card org-editor" id="expense-payment" data-record-editor tabindex="-1">
        <h2>Record confirmed external payment</h2>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $claim['revision'], 'action' => 'pay']) ?>
            <label>Payment date<input type="text" data-date-picker="date" name="paid_on"
                data-min="1000-01-01" data-max="<?= esc($today, 'attr') ?>" required></label>
            <label><?= esc(workspace_text('Payment reference')) ?><input name="payment_reference" minlength="3" maxlength="60" required></label>
            <label>Reconciliation note<textarea name="reason" rows="2" minlength="3" maxlength="120" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Record payment')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($controls['canSendToPayroll']): ?>
    <section class="card org-editor" id="expense-payroll" data-record-editor tabindex="-1">
        <h2>Draft payroll reimbursement</h2>
        <p>The reimbursement will go through one-time payroll input review.</p>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $claim['revision'], 'action' => 'payroll']) ?>
            <label><?= esc(workspace_text('Payroll month')) ?><input type="text" data-date-picker="month" name="month" required></label>
            <label>Handoff reason<textarea name="reason" rows="2" minlength="3" maxlength="120" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Create payroll draft</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<section class="card record-panel">
    <?php ob_start(); ?>
        <?php if ($changes['canPropose']): ?>
            <?= view('components/record_action', ['recordAction' => ['label' => 'Propose correction', 'href' => '#loan-correction',
                'editor' => true, 'icon' => 'edit']], ['saveData' => false]) ?>
        <?php elseif ($changes['canReview'] || $changes['canWithdraw']): ?>
            <?= view('components/record_action', ['recordAction' => ['label' => 'Review correction', 'href' => '#loan-correction-decision',
                'editor' => true, 'icon' => 'audit']], ['saveData' => false]) ?>
        <?php endif ?>
        <?php if ($changes['sourceUrl'] !== null): ?>
            <a class="button quiet" href="<?= esc($changes['sourceUrl'], 'attr') ?>">Previous schedule</a>
        <?php endif ?>
        <?php if ($changes['successorUrl'] !== null): ?>
            <a class="button quiet" href="<?= esc($changes['successorUrl'], 'attr') ?>">Revised schedule</a>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Loan corrections', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <?php if ($changes['blocked'] !== null): ?><p class="muted"><?= esc($changes['blocked']) ?></p><?php endif ?>
    <?php if ($changes['history'] !== []): ?>
        <ol class="history">
            <?php foreach ($changes['history'] as $entry): ?>
                <li><strong><?= esc($changes['actions'][$entry['action']]) ?> · <?= esc(ucfirst($entry['state'])) ?></strong>
                    <span><?= esc($entry['reference'] . ' · ' . display_date($entry['effective_on'])) ?></span>
                    <p><?= esc($entry['reason']) ?></p>
                    <?php if ($entry['review_reason'] !== null): ?><p><?= esc($entry['review_reason']) ?></p><?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>
</section>
<?php if ($changes['canPropose']): ?>
    <section class="card org-editor" id="loan-correction" data-record-editor tabindex="-1">
        <h2>Propose a loan correction</h2>
        <p>Outstanding after reconciled payroll · <?= esc($changes['balance']) ?></p>
        <?= form_open($path . '/correction', ['class' => 'stack'], ['request_key' => $changes['requestKey']]) ?>
            <label>Correction<select name="correction" data-loan-correction>
                <?php foreach ($changes['actions'] as $key => $label): ?><option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <label>Approval or external payment reference<input name="reference" maxlength="60" required></label>
            <div class="field-pair">
                <label data-loan-correction-field="payoff write_off">Confirmed date<input type="text" data-date-picker="date" name="effective_on"></label>
                <label data-loan-correction-field="payoff">Amount received<input name="confirmed_amount" inputmode="decimal" maxlength="11"></label>
                <label data-loan-correction-field="reschedule">First recovery month<input type="text" data-date-picker="month" name="first_month"></label>
                <label data-loan-correction-field="reschedule">New monthly installment<input name="installment" inputmode="decimal" maxlength="11"></label>
            </div>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" minlength="3" maxlength="160" rows="2" required></textarea></label>
            <div><button type="submit"><?= esc(workspace_text('Submit for review')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php elseif ($changes['canReview'] || $changes['canWithdraw']): ?>
    <section class="card org-editor" id="loan-correction-decision" data-record-editor tabindex="-1">
        <h2>Loan correction decision</h2>
        <p><?= esc($changes['actions'][$changes['current']['action']] . ' · ' . $changes['current']['reference']) ?></p>
        <p>Balance under review · <?= esc($changes['reviewBalance']) ?></p>
        <?= form_open($path . '/correction', ['class' => 'stack'], ['correction_id' => (string) $changes['current']['id']]) ?>
            <label><?= esc(workspace_text('Decision')) ?><select name="decision">
                <?php if ($changes['canReview']): ?><option value="approved"><?= esc(workspace_text('Approve')) ?></option><option value="declined"><?= esc(workspace_text('Decline')) ?></option>
                <?php else: ?><option value="withdrawn">Withdraw</option><?php endif ?>
            </select></label>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" minlength="3" maxlength="160" rows="2" required></textarea></label>
            <div><button type="submit"><?= esc(workspace_text('Save decision')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>

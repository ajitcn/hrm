<?php foreach ($editors as $request): ?>
    <section class="card org-editor correction-review-editor" id="<?= esc($request['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= $reviewed ? 'Correction decision' : 'Review attendance correction' ?></h2>
        <div class="correction-review-summary">
            <div>
                <strong><?= esc($request['employee_name']) ?></strong>
                <?php if (! empty($request['branch_name'])): ?>
                    <p><?= esc($request['branch_name']) ?></p>
                <?php endif ?>
                <p><?= esc($request['typeLabel']) ?> · <time datetime="<?= esc($request['work_date'], 'attr') ?>"><?= esc($request['dateLabel']) ?></time></p>
            </div>
            <?= view('components/record_cell', ['recordCell' => ['badge' => $request['personalStatus'], 'tone' => $request['statusTone']]], ['saveData' => false]) ?>
        </div>
        <?= view('App\Modules\Attendance\Views\correction_comparison', ['request' => $request], ['saveData' => false]) ?>
        <div class="attendance-correction-reason">
            <h3><?= esc($request['reasonLabel']) ?></h3>
            <p><?= esc($request['reason']) ?></p>
        </div>
        <?php if ($reviewed): ?>
            <div class="attendance-correction-reason">
                <h3>Review note<?= $request['decisionTime'] === null ? '' : ' · ' . esc($request['decisionTime']) ?></h3>
                <?php if ($request['selfReviewed']): ?><p class="muted">Reviewed by the employee under their HR access.</p><?php endif ?>
                <p><?= esc($request['decision_reason']) ?></p>
            </div>
        <?php elseif ($request['canDecide']): ?>
            <?php if ($request['ownRequest']): ?><p class="muted">You submitted this correction. Your decision and reason will be recorded in the audit history.</p><?php endif ?>
            <?= form_open($path, ['class' => 'stack'], $returnFields + [
                'request_id' => (string) $request['id'], 'page' => (string) $page, 'q' => $search, 'request_type' => $requestType,
            ]) ?>
                <label>Review reason <textarea name="reason" rows="3" maxlength="500" required></textarea></label>
                <div class="workspace-actions">
                    <button name="decision" value="approved" type="submit">Approve correction</button>
                    <button class="quiet correction-reject" name="decision" value="rejected" type="submit">Reject</button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?= form_close() ?>
        <?php else: ?>
            <p role="status">Another authorized reviewer must decide this correction.</p>
        <?php endif ?>
    </section>
<?php endforeach ?>

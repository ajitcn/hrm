<fieldset class="stack payroll-submission">
    <legend>Submission status</legend>
    <label>Save as
        <select name="submission_state" required>
            <?php if ($allowDraft): ?><option value="draft">Draft</option><?php endif ?>
            <option value="review">Send for review</option>
            <?php if ($canApproveNow): ?><option value="approved">Approved</option><?php endif ?>
        </select>
    </label>
    <?php if ($canApproveNow): ?>
        <label class="payroll-approval-reason">Approval reason (required for Approved)
            <input name="approval_reason" maxlength="250">
            <small>Approving now records you as both preparer and reviewer.</small>
        </label>
    <?php endif ?>
</fieldset>

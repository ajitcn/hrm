<section class="card org-editor" id="remove-payroll-draft" data-record-editor tabindex="-1">
    <h2>Remove draft</h2>
    <?= form_open($removal['path'], ['class' => 'stack'], ['token' => $removal['token']]) ?>
        <strong><?= esc($removal['title']) ?></strong>
        <p>This removes the draft and its payable-day worksheet for all branches. A new draft starts with a fresh review.</p>
        <p>Salary inputs, attendance records and audit history stay unchanged.</p>
        <label>Reason for removal
            <textarea name="reason" rows="3" required maxlength="250"></textarea>
        </label>
        <button type="submit" class="button danger">Remove draft</button>
    <?= form_close() ?>
</section>

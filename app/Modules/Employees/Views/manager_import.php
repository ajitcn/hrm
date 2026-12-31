<?php if ($review): ?>
    <section class="card bulk-review-summary">
        <div>
            <?php if (! $review['valid']): ?>
                <p class="feedback error" role="alert">Correct the flagged rows in Excel and choose Replace file. No changes have been applied.</p>
            <?php elseif (! $review['canApply']): ?>
                <p>All managers already match the sheet.</p>
            <?php else: ?>
                <p>Check the proposed managers before applying changes. Unchanged rows will be skipped.</p>
            <?php endif ?>
            <small class="muted">Review expires 15 minutes after upload.</small>
        </div>
        <?= form_open($path . '/discard', ['data-page-feedback' => ''], ['token' => $review['token']]) ?>
            <button type="submit" class="quiet">Discard review</button>
        <?= form_close() ?>
    </section>
    <?= view('components/record_collection', ['collection' => $review['collection']], ['saveData' => false]) ?>
    <?php if ($review['canApply']): ?>
        <?= form_open($path . '/confirm', ['class' => 'card workspace-actions', 'data-page-feedback' => ''], ['token' => $review['token']]) ?>
            <?php if ($review['removalNotice'] !== ''): ?>
                <strong><?= esc($review['removalNotice']) ?></strong>
            <?php endif ?>
            <label>Reason for assignment changes<input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc($review['button']) ?></button>
        <?= form_close() ?>
    <?php endif ?>
<?php endif ?>
<section class="card org-records record-panel">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc(site_url($action . '/reporting-lines'), 'attr') ?>">Reporting lines</a>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Manager assignment template', 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <div class="workspace-actions">
        <a class="button quiet" href="<?= esc(site_url($path . '/sample.xlsx'), 'attr') ?>" download>Download sample Excel</a>
        <span class="muted">Replace the example rows. Keep both headings and format numbers as text to preserve leading zeros.</span>
    </div>
    <dl class="configuration-facts">
        <div><dt>A · Employee Number</dt><dd>Active employee or draft. Include each employee only once.</dd></div>
        <div><dt>B · Assigned To Employee Number</dt><dd>Active reporting manager. The same manager can appear on several rows.</dd></div>
    </dl>
    <p><strong>Leave column B blank to remove the current manager.</strong> Employees omitted from the sheet keep their current manager.</p>
</section>
<section class="card org-editor" id="manager-upload" data-record-editor tabindex="-1">
    <h2>Upload manager assignments</h2>
    <p>A blank manager cell sets the employee to Unassigned after confirmation.</p>
    <?= form_open_multipart($path, ['class' => 'stack', 'data-page-feedback' => '']) ?>
        <label>Excel file (.xlsx, up to 250 rows and 1 MB)<input type="file" name="assignments_xlsx" accept=".xlsx" required></label>
        <button type="submit">Review assignments</button>
    <?= form_close() ?>
</section>

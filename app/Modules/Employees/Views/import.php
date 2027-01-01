<?php if ($review !== null): ?>
    <section class="card bulk-review-summary">
        <div>
            <h2><?= esc($org['name']) ?></h2>
            <?php if ($review['canImport']): ?>
                <p>All rows passed. Confirm the branch and employee details before creating drafts. No invitations will be sent.</p>
            <?php else: ?>
                <p class="feedback error" role="alert">Import blocked. Correct the flagged rows in your sheet and choose Replace file to check again.</p>
            <?php endif ?>
            <small class="muted">Review expires 15 minutes after upload. HRM generates numbers only for blank Employee Id cells.</small>
        </div>
        <div class="workspace-actions">
            <?= form_open($action . '/import/discard', ['data-page-feedback' => ''], ['token' => $review['token']]) ?>
                <button class="quiet" type="submit">Discard review</button>
            <?= form_close() ?>
            <?php if ($review['canImport']): ?>
                <?= form_open($action . '/import/confirm', ['data-page-feedback' => ''], ['token' => $review['token']]) ?>
                    <button type="submit"><?= esc($review['button']) ?></button>
                <?= form_close() ?>
            <?php endif ?>
        </div>
    </section>
    <?= view('components/record_collection', ['collection' => $review['collection']], ['saveData' => false]) ?>
<?php endif ?>
<section class="card org-records record-panel">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc(site_url($action . '/manager-import'), 'attr') ?>">Upload manager assignments</a>
        <a class="button quiet" href="<?= esc(site_url($action), 'attr') ?>"><?= esc(workspace_text('Employee directory')) ?></a>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Import employee drafts',
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <div class="workspace-actions">
        <a class="button quiet" href="<?= esc($sampleUrl, 'attr') ?>" download>Download sample Excel</a>
        <span class="muted">Replace both example rows with your employees. Keep the 15 headings in row 1.</span>
    </div>
    <p>Review up to 250 employees per .xlsx file (1 MB) before importing.</p>
    <p>Column A (Employee Id) sets the employee number without adding a prefix. Leave it blank for automatic numbering. Format IDs as text in Excel to keep leading zeros.</p>
    <p>Column K (Job Role) must match an existing designation name in this organization. Leave it blank to keep the designation unassigned.</p>
    <p>Use the first worksheet. Company must match <strong><?= esc($org['name']) ?></strong> and Location must match a branch below. Start dates can use DD-MM-YYYY, DD/Mon/YYYY or an Excel date.</p>
    <details>
        <summary>View the 15 column headings and import rules</summary>
        <p><?= esc($directoryHeaders) ?></p>
        <p>HRM uses the separate name fields, work email, start date, location and employment type. Reports To and Continuous Service Date are kept for reference. Month of start and length of service are skipped.</p>
    </details>
    <h3>Available branches</h3>
    <ul class="history">
        <?php foreach ($branches as $branch): ?><li><?= esc($branch['name']) ?></li><?php endforeach ?>
    </ul>
</section>
<section class="card org-editor" id="employee-import" data-record-editor tabindex="-1">
    <h2>Review employee file</h2>
    <?= form_open_multipart($action . '/import', ['class' => 'stack', 'data-page-feedback' => '']) ?>
        <label><?= esc(workspace_text('Employee file')) ?><input type="file" name="employees_xlsx" accept=".xlsx" required></label>
        <button type="submit">Review file</button>
    <?= form_close() ?>
</section>

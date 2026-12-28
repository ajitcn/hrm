<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</div>

<?php if ($canManage): ?>
    <section class="card org-editor" id="payslip-form" data-record-editor tabindex="-1">
        <h2>File a reconciled payslip</h2>
        <?= form_open_multipart($url, ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Payroll month')) ?><input type="text" data-date-picker="month" name="month" required></label>
            <label><?= esc(workspace_text('Approved payroll reference')) ?><input name="reference" maxlength="80" required></label>
            <label>PDF up to 2 MB<input type="file" name="pdf" accept="application/pdf,.pdf" required></label>
            <button type="submit"><?= esc(workspace_text('Submit for review')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php foreach ($reviewEditors as $slip): ?>
    <section class="card org-editor" id="review-payslip-<?= (int) $slip['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Review payslip')) ?></h2>
        <?= form_open($url, ['class' => 'stack'], ['action' => 'review', 'payslip_id' => (string) $slip['id']]) ?>
            <label><?= esc(workspace_text('Decision')) ?><select name="outcome" required>
                <option value="">Choose</option>
                <option value="published">Publish to employee</option>
                <option value="rejected"><?= esc(workspace_text('Reject')) ?></option>
            </select></label>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Save decision')) ?></button>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

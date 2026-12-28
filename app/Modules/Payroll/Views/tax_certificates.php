<div class="employee-section-layout">
    <?php if (isset($employeeSection)): ?>
        <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?php endif ?>
    <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>
<?php if ($manage): ?>
    <section class="card org-editor" id="certificate-upload" data-record-editor tabindex="-1">
        <h2>Upload tax certificate</h2>
        <?= form_open_multipart($path, ['class' => 'stack']) ?>
            <div class="field-pair">
                <label>Period start <input name="period_start" type="text" data-date-picker="date" required></label>
                <label>Period end <input name="period_end" type="text" data-date-picker="date" required></label>
            </div>
            <label>Verified certificate reference <input name="reference" minlength="3" maxlength="80" required></label>
            <label>Certificate PDF <input name="pdf" type="file" accept="application/pdf" required></label>
            <div><button type="submit">Submit for review</button></div>
        <?= form_close() ?>
    </section>
    <?php foreach ($certificates as $row): ?>
        <?php if (! $row['review']): ?><?php continue ?><?php endif ?>
        <section class="card org-editor" id="review-certificate-<?= (int) $row['id'] ?>" data-record-editor tabindex="-1">
            <h2>Review tax certificate</h2>
            <?= form_open($path, ['class' => 'stack'], ['action' => 'decide', 'certificate' => $row['id']]) ?>
                <label>Decision <select name="outcome"><option value="published">Publish to employee</option><option value="rejected">Reject</option></select></label>
                <label>Reason <input name="reason" minlength="3" maxlength="200" required></label>
                <div><button type="submit">Save decision</button></div>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>
<?php endif ?>

<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?php if (! $lifecycleAvailable): ?>
        <p class="feedback" role="status">Apply the deduction plan status migration to mark plans Approved and review them for closure.</p>
    <?php endif ?>
    <?php if ($salaryMissing): ?>
        <p class="feedback" role="status">Record a salary for this employee before creating a deduction plan.</p>
    <?php endif ?>
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</div>

<?php if ($form['canCreate']): ?>
    <section class="card org-editor" id="deduction-form" data-record-editor tabindex="-1">
        <h2>Add deduction plan</h2>
        <?= view('App\Modules\Employees\Views\org_employee_deductions', $form, ['saveData' => false]) ?>
    </section>
<?php endif ?>

<?php foreach ($approveEditors as $plan): ?>
    <section class="card org-editor" id="approve-plan-<?= esc($plan['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2>Mark plan approved</h2>
        <?= form_open($path, ['class' => 'stack'], ['action' => 'approve-deduction', 'plan_id' => $plan['id']]) ?>
            <p><strong><?= esc($plan['label']) ?></strong> · <?= esc($plan['description']) ?></p>
            <button type="submit">Mark approved</button>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

<?php foreach ($closeEditors as $plan): ?>
    <?= view('App\Modules\Employees\Views\deduction_closure_editor', [
        'plan' => $plan, 'path' => $path, 'returnFields' => [],
    ], ['saveData' => false]) ?>
<?php endforeach ?>

<?php foreach ($cancelEditors as $plan): ?>
    <section class="card org-editor" id="cancel-draft-<?= esc($plan['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2>Cancel deduction plan</h2>
        <?= form_open($path, ['class' => 'stack'], ['action' => 'cancel-deduction', 'plan_id' => $plan['id']]) ?>
            <p><?= esc($plan['label']) ?></p>
            <?php if ($plan['submittedCount'] > 0): ?>
                <p class="muted">Use the linked payroll input to withdraw or void a month previously recorded for payroll.</p>
            <?php endif ?>
            <label>Cancellation reason<input name="reason" maxlength="120" required></label>
            <button type="submit">Confirm cancellation</button>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

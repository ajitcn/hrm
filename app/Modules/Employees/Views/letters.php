<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <p class="muted">Review the letter before printing it or saving it as a PDF. An authorized signatory should approve the final copy.</p>
    <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>
</div>

<div class="employee-section-layout employee-location-workspace attendance-review-directory">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <?php if ($notice !== null): ?>
        <p class="employee-location-notice" role="status"><?= esc($notice) ?></p>
    <?php endif ?>

    <?php if ($pending !== []): ?>
        <div class="employee-location-requests" id="employee-location-requests" tabindex="-1">
            <?= view('components/record_collection', ['collection' => $locationRequests], ['saveData' => false]) ?>
        </div>
    <?php endif ?>

    <?= view('components/record_collection', ['collection' => $savedLocations + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</div>

<?php foreach ([$newLocation, ...$rows] as $row): ?>
    <?= view('App\Modules\Attendance\Views\location_editor_form', compact('path', 'row', 'initialCentre', 'map', 'mapSearch') + [
        'formKind' => 'employee',
        'title' => $row['revision'] === 0 ? 'Add employee location' : 'Edit employee location',
        'subject' => $employee['name'],
        'mapDetailZoom' => 14,
        'hiddenFields' => ['location_key' => $row['key'], 'revision' => (string) $row['revision']],
    ], ['saveData' => false]) ?>
<?php endforeach ?>
<?php foreach ($pending as $row): ?>
    <?= view('App\Modules\Attendance\Views\location_editor_form', compact('row', 'initialCentre', 'map', 'mapSearch') + [
        'path' => $row['action'],
        'formKind' => 'review',
        'title' => 'Review work location',
        'subject' => $employee['name'] . ' · ' . $row['label'],
        'reviewContext' => ['reference' => $row['reference'], 'submitted' => $row['submitted']],
        'mapDetailZoom' => 14,
    ], ['saveData' => false]) ?>
<?php endforeach ?>

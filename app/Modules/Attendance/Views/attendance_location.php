<div class="attendance-review-directory attendance-location-directory">
    <div class="location-status-links">
        <?= view('components/record_queue_links', ['links' => $locationLinks, 'label' => 'Branch location check'], ['saveData' => false]) ?>
    </div>
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</div>

<?php foreach ($rows as $row): ?>
    <?= view('App\Modules\Attendance\Views\location_editor_form', compact('path', 'row', 'initialCentre', 'map', 'mapSearch') + [
        'formKind' => 'branch',
        'title' => 'Edit branch attendance radius',
        'subject' => $row['name'],
        'mapDetailZoom' => 19,
        'hiddenFields' => [
            'branch_id' => (string) $row['id'], 'revision' => (string) $row['revision'],
            'return_q' => $filters['q'], 'return_status' => $filters['status'],
        ],
    ], ['saveData' => false]) ?>
<?php endforeach ?>

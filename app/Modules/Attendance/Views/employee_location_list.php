<div class="attendance-review-directory attendance-location-directory">
    <div class="location-status-links">
        <?= view('components/record_queue_links', ['links' => $locationSections, 'label' => 'Employee location sections'], ['saveData' => false]) ?>
    </div>
    <div id="location-employees">
        <?= view('components/record_collection', ['collection' => $employees + [
            'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
    </div>
    <div id="location-pending"><?= view('components/record_collection', ['collection' => $pending], ['saveData' => false]) ?></div>
    <div id="location-expiring"><?= view('components/record_collection', ['collection' => $expiring], ['saveData' => false]) ?></div>
</div>

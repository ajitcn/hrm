<?= view('components/record_search', ['recordSearch' => [
    'path' => $filterPath, 'q' => $search, 'label' => $searchLabel ?? 'Search records',
    'resetUrl' => site_url($filterPath), 'activeCount' => (int) ($search !== ''),
]], ['saveData' => false]) ?>

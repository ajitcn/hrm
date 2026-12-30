<?php if ($tabs === []): ?>
    <section class="card record-panel">
        <p>No confidential cases are available to you.</p>
    </section>
    <?php return; ?>
<?php endif ?>
<nav class="page-tabs" aria-label="Confidential case queues">
    <?php foreach ($tabs as $tab): ?>
        <a href="<?= esc($tab['url'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
    <?php endforeach ?>
</nav>
<?= view('components/record_queue_links', ['links' => $statusLinks, 'label' => 'Cases by status'], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>

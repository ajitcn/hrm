<?php if (count($sections) > 1): ?>
    <section class="card record-panel">
        <?php ob_start(); ?>
            <?= view('App\Modules\Organizations\Views\org_catalog_filter', compact('search', 'filterPath'), ['saveData' => false]) ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'All masters', 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
    </section>
<?php endif ?>

<?php foreach ($sections as $panel): ?>
    <?php ob_start(); ?>
        <?php if (count($sections) > 1 && ($canCreate ?? true)): ?>
            <?= view('components/record_action', ['recordAction' => $panel['addAction']], ['saveData' => false]) ?>
        <?php elseif (count($sections) === 1): ?>
            <?= view('App\Modules\Organizations\Views\org_catalog_filter', compact('search', 'filterPath') + [
                'searchLabel' => $panel['kind'] === 'role' ? 'Search roles or permissions' : 'Search records',
            ], ['saveData' => false]) ?>
        <?php endif ?>
    <?= view('components/record_collection', ['collection' => [
        'key' => 'catalog-' . $panel['kind'], 'heading' => $panel['title'], 'columns' => $panel['columns'],
        'meta' => $panel['meta'], 'rows' => $panel['directoryRows'] ?? $panel['rows'], 'filters' => ob_get_clean(),
        'responsiveRows' => $panel['responsiveRows'] ?? false, 'subtitleView' => $panel['subtitleView'] ?? null,
        'cellViews' => $panel['cellViews'] ?? [],
        'readOnly' => $panel['readOnly'] ?? false,
        'empty' => $search === '' ? 'No ' . strtolower($panel['title']) . ' yet.' : 'No records match these filters.',
    ]], ['saveData' => false]) ?>
<?php endforeach ?>

<?php foreach ($sections as $panel): ?>
    <?php if ($canCreate ?? true): ?>
    <section class="card org-editor" id="new-<?= esc($panel['kind'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($panel['addAction']['label']) ?></h2>
        <?= view('App\Modules\Organizations\Views\org_catalog_form', compact('action', 'viewKind') + [
            'kind' => $panel['kind'], 'label' => $panel['label'], 'item' => [], 'form' => $panel['newForm'], 'returnQuery' => '',
        ], ['saveData' => false]) ?>
    </section>
    <?php endif ?>
    <?php foreach ($panel['rows'] as $row): ?>
        <section class="card org-editor" id="catalog-<?= (int) $row['item']['id'] ?>" data-record-editor tabindex="-1">
            <h2><?= esc(workspace_text('Edit')) ?> <?= esc($row['item']['name']) ?></h2>
            <?= view('App\Modules\Organizations\Views\org_catalog_form', compact('action', 'viewKind') + [
                'kind' => $panel['kind'], 'label' => $panel['label'], 'item' => $row['item'], 'form' => $row['form'], 'returnQuery' => $search,
            ], ['saveData' => false]) ?>
        </section>
    <?php endforeach ?>
<?php endforeach ?>

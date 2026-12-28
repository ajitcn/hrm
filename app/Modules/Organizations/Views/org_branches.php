<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>

<?php if ($canCreate): ?>
<section class="card org-editor" id="branch-form" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Add branch')) ?></h2>
    <?= view('App\Modules\Organizations\Views\org_branch_form', compact('action', 'org') + ['submitLabel' => 'Add branch'], ['saveData' => false]) ?>
</section>
<?php endif ?>
<?php foreach ($editors as $branch): ?>
    <?php if ($canUpdate): ?>
    <section class="card org-editor" id="edit-branch-<?= (int) $branch['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Edit')) ?> <?= esc($branch['name']) ?></h2>
        <?= view('App\Modules\Organizations\Views\org_branch_form', compact('action', 'org', 'branch') + [
            'submitLabel' => 'Save branch',
            'hiddenFields' => ['id' => (string) $branch['id'], 'return_q' => $filters['q'], 'return_status' => $filters['status']],
        ], ['saveData' => false]) ?>
    </section>
    <?php endif ?>
    <?php if ($canArchive): ?>
    <section class="card org-editor" id="branch-status-<?= (int) $branch['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc($branch['label'] . ' ' . $branch['name']) ?></h2>
        <?= form_open($action, ['class' => 'stack'], [
            'id' => (string) $branch['id'], 'action' => $branch['action'], 'return_q' => $filters['q'], 'return_status' => $filters['status'],
        ]) ?>
            <p><?= $branch['action'] === 'archive' ? 'Suspend access to this branch while retaining its records.' : 'Restore branch access.' ?></p>
            <button type="submit"><?= esc('Confirm ' . $branch['action']) ?></button>
        <?= form_close() ?>
    </section>
    <?php endif ?>
<?php endforeach ?>

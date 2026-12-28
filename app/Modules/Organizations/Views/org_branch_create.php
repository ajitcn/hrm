<section class="card workspace-form record-panel">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Branch details']], ['saveData' => false]) ?>
    <?= view('App\Modules\Organizations\Views\org_branch_form', compact('action', 'org') + [
        'submitLabel' => 'Add branch', 'hiddenFields' => ['origin' => 'branch-create'],
    ], ['saveData' => false]) ?>
</section>

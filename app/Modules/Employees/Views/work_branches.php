<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
</div>

<?php if ($canAssign): ?>
    <section class="card org-editor" id="work-branch-form" data-record-editor tabindex="-1">
        <h2>Assign work branch</h2>
        <?= form_open($url, ['class' => 'stack']) ?>
            <fieldset class="stack assignment-options">
                <legend>Additional work branches</legend>
                <?php foreach ($availableBranches as $branch): ?>
                    <label class="check"><input type="checkbox" name="branch_ids[]" value="<?= (int) $branch['id'] ?>"> <?= esc($branch['name']) ?></label>
                <?php endforeach ?>
            </fieldset>
            <div class="field-pair">
                <label>Start date<input type="text" data-date-picker="date" name="starts_on" data-min="<?= esc($today, 'attr') ?>" required></label>
                <label>End date (optional)<input type="text" data-date-picker="date" name="ends_on" data-min="<?= esc($today, 'attr') ?>"></label>
            </div>
            <p class="muted">The end date is inclusive. Leave it blank for an open-ended assignment.</p>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" required maxlength="200"></label>
            <button type="submit">Assign branch</button>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['editor'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2>Revoke work branch</h2>
        <?= form_open($url, ['class' => 'stack'], ['revoke' => (string) $editor['id']]) ?>
            <p class="work-branch-editor-context">
                <strong><?= esc($editor['name']) ?></strong>
                <span><?= esc($editor['starts']) ?> · <?= esc($editor['ends']) ?></span>
            </p>
            <p class="muted">The assignment stays in the history after access is revoked.</p>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" required maxlength="200"></label>
            <button type="submit">Revoke branch</button>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

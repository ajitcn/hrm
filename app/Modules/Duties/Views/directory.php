<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>

<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor" id="field-duty-new" data-record-editor tabindex="-1">
        <h2><?= esc($primaryRecordAction['label']) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $requestKey]) ?>
            <?php if ($team): ?>
                <label><?= esc(workspace_text('Employee')) ?><select name="employee_id" required>
                    <option value=""><?= esc(workspace_text('Select employee')) ?></option>
                    <?php foreach ($assignees as $employee): ?>
                        <option value="<?= (int) $employee['id'] ?>"><?= esc($employee['name'] . ' · ' . $employee['branch_name']) ?></option>
                    <?php endforeach ?>
                </select></label>
            <?php endif ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Duty title')) ?><input name="title" minlength="3" maxlength="120" required></label>
                <label><?= esc(workspace_text('Duty type')) ?><select name="kind">
                    <?php foreach ($kinds as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select></label>
            </div>
            <div class="field-pair">
                <label><?= esc(workspace_text('Start date')) ?><input type="text" data-date-picker="date" name="starts_on" required></label>
                <label><?= esc(workspace_text('End date')) ?><input type="text" data-date-picker="date" name="ends_on" required></label>
            </div>
            <div class="field-pair">
                <label><?= esc(workspace_text('Work branch')) ?><select name="work_branch_id">
                    <option value="">Off site or branch not listed</option>
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"><?= esc($branch['name']) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label><?= esc(workspace_text('Destination')) ?><input name="destination" maxlength="120" aria-describedby="duty-destination-help"></label>
            </div>
            <small id="duty-destination-help">Enter the location or requested branch if it is missing from the list.</small>
            <div class="field-pair">
                <label>Cost centre<input name="cost_center" maxlength="40"></label>
                <label>Internal case reference<input name="case_reference" maxlength="40" aria-describedby="duty-reference-help"></label>
            </div>
            <small id="duty-reference-help">Use an internal code only. Keep patient and clinical details out of this record.</small>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Submit for approval')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

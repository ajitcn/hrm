<?php if ($queue === null): ?>
    <p class="card empty-state">Apply the one-time payroll inputs migration to open this workspace.</p>
<?php else: ?>
    <?php if (isset($queue['sheet'])): ?>
        <?= view('App\Modules\Payroll\Views\payroll_batch', $queue['sheet'], ['saveData' => false]) ?>
    <?php endif ?>
    <?php if ($queue['locked']): ?>
        <p class="card" role="status"><strong>Payroll locked.</strong> Use Filters to select an open month for new adjustments.</p>
    <?php endif ?>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $queue['collection'] + [
        'navigation' => $queue['emptyAction'] ? view('components/record_action', ['recordAction' => $queue['emptyAction']], ['saveData' => false]) : '',
        'filters' => view('App\Modules\Payroll\Views\payroll_input_filters', ['queue' => $queue], ['saveData' => false]),
        'afterToolbar' => view('components/record_status_tabs', ['tabs' => $queue['statusTabs'], 'label' => 'Payroll input status'], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $queue['pager'], ['saveData' => false]) ?>
    <?php if ($queue['canCreate']): ?>
        <section class="card org-editor" id="new-payroll-input" data-record-editor tabindex="-1">
            <h2><?= esc($queue['editorTitle']) ?></h2>
            <?= form_open($queue['path'], ['class' => 'stack', 'autocomplete' => 'off'], $queue['hidden']) ?>
                <?php if ($queue['source'] !== null): ?>
                    <?php if ($queue['locked']): ?>
                        <p role="status">The selected month is locked. Check the proposed recovery month before saving.</p>
                    <?php endif ?>
                    <dl class="attendance-dashboard-facts">
                        <div><dt><?= esc(workspace_text('Employee')) ?></dt><dd><?= esc($queue['source']['employee']) ?></dd></div>
                        <div><dt>Advance payment</dt><dd><?= esc($queue['source']['reference']) ?> · <?= esc($queue['source']['paidOn']) ?></dd></div>
                        <div><dt>Available to schedule</dt><dd><?= esc($queue['source']['available']) ?></dd></div>
                    </dl>
                    <label>Recovery reference<input name="reference" maxlength="60" required></label>
                <?php else: ?>
                    <div class="field-pair">
                        <label><?= esc(workspace_text('Employee')) ?>
                            <select name="employee_id" required>
                                <option value=""><?= esc(workspace_text('Select employee')) ?></option>
                                <?php foreach ($queue['employees'] as $employee): ?>
                                    <option value="<?= $employee['id'] ?>"<?= $employee['selected'] ? ' selected' : '' ?>><?= esc($employee['label']) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <label><?= esc(workspace_text('Source reference')) ?><input name="reference" maxlength="60" required></label>
                    </div>
                <?php endif ?>
                <?= view('App\Modules\Payroll\Views\payroll_input_fields', ['fields' => $queue['form']], ['saveData' => false]) ?>
                <?= view('App\Modules\Payroll\Views\submission_choice', ['canApproveNow' => $queue['canApproveNow'], 'allowDraft' => true], ['saveData' => false]) ?>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit">Save input</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endif ?>

<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <section class="card record-panel employment-timeline" aria-labelledby="employment-timeline-heading">
        <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', [
                'activeFilterCount' => $timeline['activeFilterCount'], 'context' => '',
            ], ['saveData' => false]) ?>
            <?= form_open($url, ['method' => 'get', 'aria-label' => 'Filter employment history']) ?>
                <label>Event type
                    <select name="category">
                        <option value="">All types</option>
                        <?php foreach ($timeline['categories'] as $key => $category): ?>
                            <option value="<?= esc($key, 'attr') ?>"<?= $key === $timeline['category'] ? ' selected' : '' ?>>
                                <?= esc($category['label']) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Timing
                    <select name="timing">
                        <option value="">All dates</option>
                        <option value="scheduled"<?= $timeline['scheduledOnly'] ? ' selected' : '' ?>>Scheduled only</option>
                    </select>
                </label>
                <div class="workspace-actions">
                    <button type="submit">Apply filters</button>
                    <?php if ($timeline['activeFilterCount'] > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url($url), 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
        <?= view('components/record_actions', ['actions' => $historyActions, 'recordName' => 'employment history'], ['saveData' => false]) ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Employment timeline', 'headingId' => 'employment-timeline-heading',
            'meta' => 'Showing ' . $timeline['shown'] . ' of ' . $timeline['total'] . ' entries · Newest effective date first',
            'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>

        <?php if ($timeline['groups'] === []): ?>
            <div class="employee-directory-empty">
                <?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?>
                <p><?= $timeline['total'] === 0 ? 'No employment changes recorded yet.' : 'No entries match these filters.' ?></p>
                <?php if ($timeline['activeFilterCount'] > 0): ?>
                    <a href="<?= esc(site_url($url), 'attr') ?>">Clear filters</a>
                <?php endif ?>
            </div>
        <?php else: ?>
            <?php foreach ($timeline['groups'] as $month => $entries): ?>
                <section class="employment-timeline-month">
                    <h3><?= esc($month) ?></h3>
                    <ol>
                        <?php foreach ($entries as $event): ?>
                            <li class="employment-event" data-category="<?= esc($event['category'], 'attr') ?>">
                                <span class="employment-event-icon">
                                    <?= view('components/icon', ['icon' => $event['style']['icon']], ['saveData' => false]) ?>
                                </span>
                                <div class="employment-event-content">
                                    <header>
                                        <h4><?= esc($event['label']) ?></h4>
                                        <time datetime="<?= esc($event['effective_date'], 'attr') ?>"><?= esc($event['dateLabel']) ?></time>
                                    </header>
                                    <div class="employment-event-tags">
                                        <span class="badge"><?= esc($event['style']['label']) ?></span>
                                        <?php if ($event['scheduled']): ?>
                                            <span class="badge employment-event-scheduled">Scheduled</span>
                                        <?php endif ?>
                                    </div>
                                    <?php if ($event['items'] !== []): ?>
                                        <ul>
                                            <?php foreach ($event['items'] as $item): ?>
                                                <li><?= esc($item) ?></li>
                                            <?php endforeach ?>
                                        </ul>
                                    <?php endif ?>
                                    <?php if (isset($event['recoveryUrl'])): ?>
                                        <a class="employment-recovery-link" href="<?= esc($event['recoveryUrl'], 'attr') ?>">Schedule recovery</a>
                                    <?php endif ?>
                                </div>
                            </li>
                        <?php endforeach ?>
                    </ol>
                </section>
            <?php endforeach ?>
        <?php endif ?>
    </section>
</div>

<?php if ($canManage): ?>
    <section class="card org-editor" id="employment-status" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Manage employment status')) ?></h2>
        <?= form_open($url, ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Action')) ?>
                <select name="action" required>
                    <option value=""><?= esc(workspace_text('Choose an action')) ?></option>
                    <?php if ($exited): ?>
                        <option value="rehired"><?= esc(workspace_text('Rehire')) ?></option>
                    <?php else: ?>
                        <?php if ($employee['active']): ?>
                            <option value="deactivated"><?= esc(workspace_text('Deactivate')) ?></option>
                        <?php else: ?>
                            <option value="reactivated"><?= esc(workspace_text('Reactivate')) ?></option>
                        <?php endif ?>
                        <option value="exited"><?= esc(workspace_text('Record exit')) ?></option>
                    <?php endif ?>
                </select>
            </label>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <p class="employment-form-note">Changes apply immediately. Recording exit deactivates the employee and revokes their organization access. After rehire, review access under Users &amp; access.</p>
            <button type="submit"><?= esc(workspace_text('Save employment change')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($designations !== []): ?>
    <section class="card org-editor" id="record-promotion" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Record promotion')) ?></h2>
        <?= form_open($url, ['class' => 'stack'], ['action' => 'promote', 'current_designation' => (string) ($employee['designation_id'] ?? '')]) ?>
            <p class="employment-form-note">The new designation takes effect today in the employee’s home branch. Record any pay change under Salary details.</p>
            <label><?= esc(workspace_text('New designation')) ?>
                <select name="designation_id" required>
                    <option value=""><?= esc(workspace_text('Choose a designation')) ?></option>
                    <?php foreach ($designations as $id => $name): ?>
                        <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Save promotion')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canRecordAdvance): ?>
    <section class="card org-editor" id="record-advance" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Record advance payment')) ?></h2>
        <?= form_open($advanceUrl, ['class' => 'stack'], ['action' => 'record']) ?>
            <p class="employment-form-note">Use the payment date and reference from an advance already paid outside HRM.</p>
            <div class="field-pair">
                <label>Payment date<input type="text" data-date-picker="date" name="paid_on" data-max="<?= esc($today, 'attr') ?>" required></label>
                <label>Amount (<?= esc($org['currency']) ?>)<input type="number" name="amount" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" required></label>
            </div>
            <label><?= esc(workspace_text('Payment reference')) ?><input name="reference" maxlength="80" pattern="[A-Za-z0-9][A-Za-z0-9._\/\-]{0,79}" required></label>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Save advance payment record')) ?></button>
        <?= form_close() ?>
    </section>
    <?php if ($advanceOptions !== []): ?>
        <section class="card org-editor" id="void-advance" data-record-editor tabindex="-1">
            <h2>Void advance record</h2>
            <?= form_open($advanceUrl, ['class' => 'stack'], ['action' => 'void']) ?>
                <p class="employment-form-note">Use this to correct an entry in Employee history. Handle any payment reversal through your usual payment process.</p>
                <label>Advance record
                    <select name="advance_id" required>
                        <option value="">Choose a payment</option>
                        <?php foreach ($advanceOptions as $id => $label): ?>
                            <option value="<?= (int) $id ?>"><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label><?= esc(workspace_text('Correction reason')) ?><input name="reason" maxlength="200" required></label>
                <button type="submit">Void record</button>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endif ?>

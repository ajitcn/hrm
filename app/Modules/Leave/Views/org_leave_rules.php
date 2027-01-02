<?php if ($kind === 'routing' && $singleLevel): ?>
    <section class="card">
        <h2>Approval settings</h2>
        <p>One eligible reviewer decides each new request. Existing requests keep their original route.</p>
        <p>Standard reviewer access lets the reporting manager or an authorized reviewer decide. Manager rules fall back to standard access when no eligible manager is available. Named rules require the selected reviewer.</p>
        <p>Choose the leave type and branch below. Attendance, work and expense reviews use their existing role permissions. Payroll checks remain separate.</p>
    </section>
<?php endif ?>
<nav class="page-tabs" aria-label="Leave rule categories">
    <?php foreach ($links as $link): ?>
        <a href="<?= esc($link['url'], 'attr') ?>"<?= $link['current'] ? ' aria-current="page"' : '' ?>><?= esc($link['label']) ?></a>
    <?php endforeach ?>
</nav>

<section class="card record-panel policy-defaults-summary">
    <?php if ($types === []): ?>
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => $label]], ['saveData' => false]) ?>
        <p class="empty-state">Create an eligible leave type in Leave types &amp; balances to configure this rule.</p>
    <?php else: ?>
        <?php ob_start(); ?>
            <details class="filter-panel">
                <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => ''], ['saveData' => false]) ?>
                <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter leave rules'], ['kind' => $kind]) ?>
                    <div class="field-pair">
                        <label><?= esc(workspace_text('Scope')) ?><select name="branch">
                            <option value="0"><?= esc(workspace_text('Whole organization')) ?></option>
                            <?php foreach ($branches as $id => $name): ?>
                                <option value="<?= (int) $id ?>"<?= (int) $id === $branchId ? ' selected' : '' ?>><?= esc(plain_label($name)) ?></option>
                            <?php endforeach ?>
                        </select></label>
                        <label><?= esc(workspace_text('Leave type')) ?><select name="type_id">
                            <?php foreach ($types as $id => $name): ?>
                                <option value="<?= (int) $id ?>"<?= (int) $id === $typeId ? ' selected' : '' ?>><?= esc($name) ?></option>
                            <?php endforeach ?>
                        </select></label>
                    </div>
                    <label><?= esc(workspace_text('Effective date')) ?><input type="text" data-date-picker="date" name="effective_date" value="<?= esc($date, 'attr') ?>" required></label>
                    <div class="workspace-actions">
                        <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                        <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Reset</a><?php endif ?>
                    </div>
                <?= form_close() ?>
            </details>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $label,
            'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?= view('App\Modules\Organizations\Views\settings_scope', [
            'fields' => $scopeContext, 'readOnly' => $date < $today,
        ], ['saveData' => false]) ?>
        <dl class="configuration-facts">
            <?php foreach ($ruleSummary as $caption => $value): ?>
                <div><dt><?= esc($caption) ?></dt><dd><?= esc($value) ?></dd></div>
            <?php endforeach ?>
        </dl>
        <?php if ($date < $today): ?>
            <p class="muted">Past rules are read-only.</p>
        <?php endif ?>
    <?php endif ?>
</section>
<?php if ($types !== [] && $date >= $today): ?>
    <section class="card org-editor" id="leave-rule-editor" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Edit')) ?> <?= esc(strtolower($label)) ?> rule</h2>
        <p class="policy-defaults-editor-context"><?= esc($filterContext) ?></p>
        <?= form_open($path, ['class' => 'stack leave-rule-form'], [
            'kind' => $kind, 'branch' => (string) $branchId, 'type_id' => (string) $typeId,
            'effective_date' => $date, 'revision' => (string) $revision,
        ]) ?>
            <fieldset class="stack">
                <legend><?= esc(workspace_text('Rule settings')) ?></legend>
                <label><?= esc(workspace_text('Rule')) ?><select name="mode">
                    <?php foreach ($modeOptions as $value => $option): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $mode === $value ? ' selected' : '' ?>><?= esc($option) ?></option>
                    <?php endforeach ?>
                </select></label>
                <?php if ($kind === 'routing'): ?>
                    <label data-leave-named-reviewer>Assigned reviewer<select name="reviewer_id">
                        <option value=""><?= esc(workspace_text('Choose a reviewer')) ?></option>
                        <?php foreach ($reviewers as $id => $name): ?>
                            <option value="<?= (int) $id ?>"<?= (int) ($settings['reviewer_id'] ?? 0) === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </select></label>
                    <p class="muted">Reassignment replaces the current reviewer. It does not add an approval step.</p>
                    <div class="field-pair">
                        <label>Escalate after (hours)
                            <input type="number" name="escalation_hours" min="1" max="720" placeholder="Disabled" value="<?= esc((string) ($settings['escalation_hours'] ?? ''), 'attr') ?>">
                        </label>
                        <label>Escalation reviewer<select name="escalation_user_id">
                            <option value=""><?= esc(workspace_text('Choose a reviewer')) ?></option>
                            <?php foreach ($reviewers as $id => $name): ?>
                                <option value="<?= (int) $id ?>"<?= (int) ($settings['escalation_user_id'] ?? 0) === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                            <?php endforeach ?>
                        </select></label>
                    </div>
                <?php else: ?>
                    <label data-leave-rule-days><?= $kind === 'carry' ? 'Maximum days to carry' : 'Days to credit' ?>
                        <input type="number" name="days" min="0.5" max="366" step="0.5" value="<?= esc($days, 'attr') ?>">
                    </label>
                    <?php if ($kind === 'comp_off'): ?>
                        <label data-leave-rule-qualifier>Minimum net work minutes<input type="number" name="minutes" min="1" max="1440" value="<?= esc((string) ($settings['minutes'] ?? ''), 'attr') ?>"></label>
                        <label data-leave-rule-qualifier>Expires after (calendar days from work date)
                            <input type="number" name="expiry_days" min="1" max="366" placeholder="No rolling expiry" value="<?= esc((string) ($settings['expiry_days'] ?? ''), 'attr') ?>">
                        </label>
                    <?php elseif ($kind === 'accrual'): ?>
                        <label class="onboarding-task" data-leave-rule-qualifier><input type="checkbox" name="scheduled" value="1"<?= ! empty($settings['scheduled']) ? ' checked' : '' ?>> Post automatically on scheduled runs</label>
                        <p class="muted">Choose Annual grant for a fresh allowance each year. The rule must be effective by 1 January of the renewal year. To schedule a future change, select its effective date in Filters before opening the editor.</p>
                    <?php elseif ($kind === 'carry'): ?>
                        <label class="onboarding-task" data-leave-rule-qualifier><input type="checkbox" name="scheduled" value="1"<?= ! empty($settings['scheduled']) ? ' checked' : '' ?>> Automatically close the previous balance year</label>
                        <p class="muted">Choose capped carry-forward to retain unused days up to the limit, or choose expiry to carry nothing. Keep the rule disabled to leave year close off. Automatic closing applies when the rule is effective by 1 January.</p>
                    <?php endif ?>
                <?php endif ?>
                <label><?= esc(workspace_text('Reason for change')) ?><textarea name="reason" rows="2" required maxlength="500"></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit"><?= esc(workspace_text('Save rule')) ?></button>
                </div>
            </fieldset>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?= view('components/record_collection', ['collection' => $historyCollection], ['saveData' => false]) ?>

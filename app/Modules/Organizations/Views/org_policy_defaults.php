<section class="card record-panel policy-defaults-summary" data-defaults-kind="<?= esc($kind, 'attr') ?>">
    <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', [
                'activeFilterCount' => $activeFilterCount,
            ], ['saveData' => false]) ?>
            <?= form_open($defaultsPath, ['method' => 'get', 'class' => 'stack', 'aria-label' => 'Filter defaults']) ?>
                <div class="field-pair">
                    <label>Applies to
                        <select name="branch">
                            <?php if ($canUseCompanyScope): ?><option value="0"><?= esc(workspace_text('Whole organization')) ?></option><?php endif ?>
                            <?php foreach ($branches as $id => $branch): ?>
                                <option value="<?= (int) $id ?>"<?= $branchId === (int) $id ? ' selected' : '' ?>><?= esc(plain_label($branch['name'])) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label>Effective date
                        <input type="text" data-date-picker="date" name="date" value="<?= esc($date, 'attr') ?>" required>
                    </label>
                </div>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                    <?php if ($activeFilterCount > 0): ?>
                        <a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Defaults on the selected date',
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?= view('App\Modules\Organizations\Views\settings_scope', [
        'fields' => $scopeContext, 'readOnly' => $date < $today,
    ], ['saveData' => false]) ?>
    <?php if ($policyRulesUrl !== null): ?>
        <p class="muted">Assigned <a href="<?= esc($policyRulesUrl, 'attr') ?>">leave policy rules</a> override individual defaults. Other settings are inherited.</p>
    <?php endif ?>
    <dl class="configuration-facts">
        <?php if ($floatingAllowance !== null): ?>
            <div class="floating-allowance-fact">
                <dt>Annual floating holiday choices</dt>
                <dd><span class="badge <?= $floatingAllowance['limit'] > 0 ? 'employee-status-badge' : 'badge-neutral' ?>"<?= $floatingAllowance['limit'] > 0 ? ' data-status-tone="success"' : '' ?>>
                    <?= $floatingAllowance['limit'] > 0 ? (int) $floatingAllowance['limit'] . ' per employee' : 'Disabled' ?>
                </span></dd>
                <dd class="muted"><?= esc($floatingAllowance['source']) ?></dd>
            </div>
        <?php endif ?>
        <?php foreach ($summary as $label => $value): ?>
            <div<?php if ($kind === 'work'): ?> data-work-field="<?= esc($summaryKeys[$label], 'attr') ?>"
                data-work-tone="<?= esc($workTones[$label], 'attr') ?>" data-work-source="<?= esc($summarySources[$label], 'attr') ?>"<?php endif ?>>
                <dt><?= esc($label) ?></dt><dd><?= esc((string) $value) ?></dd>
                <dd class="settings-value-source"><?= esc($summarySources[$label]) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
    <?php if ($date < $today || $revisionDate !== null || isset($floatingAllowance['optionsUrl'])): ?>
        <div class="policy-defaults-footer">
            <?php if ($date < $today): ?>
                <p class="muted">Past settings are read-only. Choose today or a future date in Filters to edit.</p>
            <?php elseif ($revisionDate !== null): ?>
                <p class="muted">Last revision for this scope effective <?= esc(display_date($revisionDate)) ?>.</p>
            <?php endif ?>
            <?php if (isset($floatingAllowance['optionsUrl'])): ?>
                <?= view('components/record_action', ['recordAction' => [
                    'label' => 'Manage floating holiday options', 'href' => $floatingAllowance['optionsUrl'], 'quiet' => true, 'icon' => 'calendar',
                ]], ['saveData' => false]) ?>
            <?php endif ?>
        </div>
    <?php endif ?>
</section>

<?= view('components/record_collection', ['collection' => $revisionCollection], ['saveData' => false]) ?>

<?php if ($date >= $today): ?>
    <section class="card org-editor" id="defaults-editor" data-record-editor tabindex="-1" data-defaults-kind="<?= esc($kind, 'attr') ?>">
        <h2><?= esc(workspace_text('Edit')) ?> <?= $kind === 'work' ? 'work' : 'leave' ?> defaults</h2>
        <p class="policy-defaults-editor-context"><?= esc($filterContext) ?></p>
        <?= form_open($defaultsPath, ['class' => 'stack'], [
            'branch' => (string) ($branchId ?? 0), 'effective_date' => $date, 'revision' => (string) $revisionId,
        ]) ?>
                <?php if ($kind === 'work'): ?>
                    <fieldset class="stack" data-work-section="assignments">
                        <legend>Default employee assignments</legend>
                        <p class="muted">New hires use these assignments for their start date. Attendance uses the default shift to check recorded arrivals when an employee has no assigned shift.</p>
                        <div class="field-pair">
                            <?php foreach ($assignmentLabels as $key => $label): ?>
                                <label><?= esc($label) ?>
                                    <select name="<?= esc($key, 'attr') ?>_id">
                                        <?php if ($branchId !== null): ?>
                                            <option value="inherit">Inherit · <?= esc($masters[$key][$inherited[$key . '_id'] ?? 0] ?? 'Unassigned') ?></option>
                                        <?php endif ?>
                                        <option value=""<?= array_key_exists($key . '_id', $settings) && $settings[$key . '_id'] === null ? ' selected' : '' ?>><?= esc(workspace_text('Unassigned')) ?></option>
                                        <?php foreach ($masters[$key] ?? [] as $masterId => $masterName): ?>
                                            <option value="<?= (int) $masterId ?>"<?= ($settings[$key . '_id'] ?? null) === (int) $masterId ? ' selected' : '' ?>><?= esc(plain_label($masterName)) ?></option>
                                        <?php endforeach ?>
                                    </select>
                                </label>
                            <?php endforeach ?>
                        </div>
                    </fieldset>
                    <fieldset class="stack" data-work-section="hours">
                        <legend>Minimum working hours</legend>
                        <label>Daily attendance rule
                            <select name="hours_mode" required>
                                <?php if ($branchId !== null): ?>
                                    <option value="inherit"<?= $hours['mode'] === 'inherit' ? ' selected' : '' ?>>Inherit organization settings</option>
                                <?php endif ?>
                                <option value="off"<?= $hours['mode'] === 'off' ? ' selected' : '' ?>>Disabled</option>
                                <option value="on"<?= $hours['mode'] === 'on' ? ' selected' : '' ?>>Fixed working hours</option>
                                <option value="contract"<?= $hours['mode'] === 'contract' ? ' selected' : '' ?>>Employee contracted hours</option>
                            </select>
                        </label>
                        <div class="field-pair" data-hours-fields="on">
                            <label>Present from (HH:MM)
                                <input type="text" name="present_hours" value="<?= esc($hours['full'], 'attr') ?>" maxlength="5" placeholder="08:00">
                            </label>
                            <label>Half-day from (HH:MM)
                                <input type="text" name="half_day_hours" value="<?= esc($hours['half'], 'attr') ?>" maxlength="5" placeholder="04:00">
                            </label>
                        </div>
                        <div class="stack" data-hours-fields="contract">
                            <div class="field-pair">
                                <label>Present from (%)
                                    <input type="number" name="present_percent" min="2" max="100" value="<?= (int) $hours['presentPercent'] ?>">
                                </label>
                                <label>Half-day from (%)
                                    <input type="number" name="half_percent" min="1" max="99" value="<?= (int) $hours['halfPercent'] ?>">
                                </label>
                            </div>
                            <small>The daily target is the employee’s weekly contract divided by scheduled workdays, Monday to Sunday. For example, 40 hours over 5 days gives 8 hours per day. Missing hours or weekly-off patterns require review.</small>
                            <small>Shortfall and extra time are measured against the target. Extra time requires separate overtime approval for payment.</small>
                        </div>
                        <small>Below the Half-day minimum counts as Absent. Completed sessions are added together after the shift. Gaps and breaks do not count.</small>
                        <small>Half-day and Absent reduce payable time by half a day and one day respectively. Approved time off is protected. Payroll review still applies.</small>
                    </fieldset>
                    <fieldset class="stack" data-work-section="remote">
                        <legend>Attendance and remote work</legend>
                        <div class="field-pair">
                            <label>Late arrival grace period (minutes)
                                <input type="number" name="late_grace_minutes" min="0" max="120"
                                    value="<?= esc((string) ($settings['late_grace_minutes'] ?? ($branchId === null ? 0 : '')), 'attr') ?>"
                                    <?= $branchId === null ? 'required' : 'placeholder="' . esc('Inherit · ' . ($inherited['late_grace_minutes'] ?? 0), 'attr') . '"' ?>>
                                <small>Tap In after the shift start plus this allowance is marked Late. The exact cutoff is on time. Enter zero for no allowance.</small>
                                <?php if ($branchId === null): ?><small>Applies to existing and new employees from the effective date. Branches inherit it unless they have their own grace period.</small>
                                <?php else: ?><small>Leave blank to inherit the organization’s grace period.</small><?php endif ?>
                            </label>
                            <label>Monthly WFH allowance in half-days
                                <input type="number" name="wfh_monthly_half_days" min="0" max="62"
                                    value="<?= esc((string) ($settings['wfh_monthly_half_days'] ?? ($branchId === null ? 0 : '')), 'attr') ?>"
                                    <?= $branchId === null ? 'required' : 'placeholder="' . esc('Inherit · ' . ($inherited['wfh_monthly_half_days'] ?? 0), 'attr') . '"' ?>>
                                <small>Two half-days make one day. Enter zero to disable requests.</small>
                            </label>
                        </div>
                    </fieldset>
                <?php else: ?>
                    <fieldset class="stack floating-allowance-editor">
                        <legend>Floating holidays</legend>
                        <label>Annual floating holiday choices
                            <input type="number" name="floating_holiday_limit" min="0" max="366" aria-describedby="floating-allowance-help"
                                value="<?= esc((string) ($settings['floating_holiday_limit'] ?? ($branchId === null ? 0 : '')), 'attr') ?>"
                                <?= $branchId === null ? 'required' : 'placeholder="' . esc('Inherit · ' . ($inherited['floating_holiday_limit'] ?? 0), 'attr') . '"' ?>>
                        </label>
                        <p class="muted" id="floating-allowance-help">The allowance applies on the date of each published holiday. Enter zero to disable choices.<?= $branchId !== null ? ' Leave blank to inherit the organization allowance.' : '' ?></p>
                    </fieldset>
                    <fieldset class="stack leave-eligibility-mode">
                        <legend>Regular leave requests</legend>
                        <label>Leave types employees can request
                            <select name="leave_mode">
                                <?php if ($branchId !== null): ?>
                                    <option value="inherit">Inherit organization eligibility</option>
                                <?php endif ?>
                                <option value="all"<?= ($settings['leave_mode'] ?? '') === 'all' ? ' selected' : '' ?>>All active types</option>
                                <option value="selected"<?= ($settings['leave_mode'] ?? '') === 'selected' ? ' selected' : '' ?>>Selected types only</option>
                                <option value="none"<?= ($settings['leave_mode'] ?? '') === 'none' ? ' selected' : '' ?>>Disable new leave requests</option>
                            </select>
                        </label>
                        <?php if ($leaveTypes !== []): ?>
                            <fieldset class="stack leave-eligibility-options">
                                <legend>Allowed leave types</legend>
                                <?php foreach ($leaveTypes as $type): ?>
                                    <label class="onboarding-task">
                                        <input type="checkbox" name="leave_type_ids[]" value="<?= (int) $type['id'] ?>"
                                            <?= in_array((int) $type['id'], $settings['leave_type_ids'] ?? [], true) ? 'checked' : '' ?>>
                                        <?= esc(plain_label($type['name'])) ?>
                                    </label>
                                <?php endforeach ?>
                            </fieldset>
                        <?php endif ?>
                        <label>Maximum chargeable days per request (0 for no limit)
                            <input type="number" name="max_leave_days" min="0" max="366"
                                value="<?= esc((string) ($settings['max_leave_days'] ?? ($branchId === null ? 0 : '')), 'attr') ?>"
                                <?= $branchId === null ? 'required' : 'placeholder="' . esc('Inherit · ' . ($inherited['max_leave_days'] ?? 0), 'attr') . '"' ?>>
                        </label>
                    </fieldset>
                    <fieldset class="stack leave-eligibility-mode">
                        <legend>Probation leave eligibility</legend>
                        <p class="muted">Applies to new requests from the joining date until probation is confirmed. The regular leave rules also apply.</p>
                        <label>Leave types during probation
                            <select name="probation_leave_mode">
                                <?php if ($branchId !== null): ?>
                                    <option value="inherit">Inherit organization probation eligibility</option>
                                <?php endif ?>
                                <option value="regular"<?= ($settings['probation_leave']['mode'] ?? '') === 'regular' ? ' selected' : '' ?>>Same as regular eligibility</option>
                                <option value="selected"<?= ($settings['probation_leave']['mode'] ?? '') === 'selected' ? ' selected' : '' ?>>Selected types only</option>
                            </select>
                        </label>
                        <?php if ($leaveTypes !== []): ?>
                            <fieldset class="stack leave-eligibility-options">
                                <legend>Allowed leave types during probation</legend>
                                <?php foreach ($leaveTypes as $type): ?>
                                    <label class="onboarding-task">
                                        <input type="checkbox" name="probation_leave_type_ids[]" value="<?= (int) $type['id'] ?>"
                                            <?= in_array((int) $type['id'], $settings['probation_leave']['type_ids'] ?? [], true) ? 'checked' : '' ?>>
                                        <?= esc(plain_label($type['name'])) ?>
                                    </label>
                                <?php endforeach ?>
                            </fieldset>
                        <?php endif ?>
                    </fieldset>
                <?php endif ?>
                <label><?= esc(workspace_text('Reason for change')) ?><textarea name="reason" rows="2" maxlength="500" required></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit">Save settings for <?= esc(display_date($date)) ?></button>
                </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

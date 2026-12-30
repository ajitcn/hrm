<nav class="page-tabs" aria-label="Leave setup">
    <a href="<?= site_url("organization/$companyId/leave/setup") ?>">Leave types</a>
    <a href="<?= site_url($path) ?>" aria-current="page">Policy rules</a>
    <a href="<?= site_url("organization/$companyId/leave/setup") ?>?view=balances">Employee balances</a>
    <a href="<?= site_url("organization/$companyId/settings/defaults/leave") ?>">Leave defaults</a>
</nav>
<?php if (!$ready): ?>
    <p role="status" class="feedback">Apply the leave policy versions migration to configure employee rules.</p>
<?php elseif (!$policies): ?>
    <p class="card empty-state">Create a leave policy under Organization masters before setting its rules.</p>
<?php else: ?>
    <section class="card stack">
        <?= form_open($path, ['method' => 'get', 'class' => 'stack', 'aria-label' => 'Choose policy and effective date']) ?>
            <div class="field-pair">
                <label>Leave policy
                    <select name="policy" required>
                        <?php foreach ($policies as $id => $name): ?>
                            <option value="<?= (int) $id ?>"<?= $policy === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Effective date
                    <input name="date" type="text" data-date-picker="date" value="<?= esc($date, 'attr') ?>" required>
                </label>
            </div>
            <div class="workspace-actions"><button type="submit" class="quiet">Show rules</button></div>
        <?= form_close() ?>
        <h2><?= esc($policies[$policy]) ?> · <?= esc(display_date($date)) ?></h2>
        <p class="muted">
            <?= $revision ? 'Rules effective from ' . esc(display_date($revision['effective_date'])) : 'Using organization and branch defaults' ?>.
            Assign this policy in Attendance &amp; Leaves or a dated work schedule.
        </p>
        <dl class="configuration-facts">
            <div><dt>Maximum days per request</dt><dd><?= isset($settings['max_leave_days']) ? ($settings['max_leave_days'] ?: 'No limit') : 'Use leave defaults' ?></dd></div>
            <div><dt>Floating holidays per year</dt><dd><?= esc((string) ($settings['floating_holiday_limit'] ?? 'Use leave defaults')) ?></dd></div>
        </dl>
        <?php if (!$rows): ?><p class="empty-state">Add active types in Leave setup to define entitlements.</p><?php endif ?>
        <?php foreach ($rows as $row): ?>
            <section class="employee-profile-section">
                <h3><?= esc($row['name']) ?></h3>
                <dl class="configuration-facts">
                    <?php foreach ($row['fields'] as $field): ?>
                        <div><dt><?= esc($field['label']) ?></dt><dd><?= esc($field['description']) ?></dd></div>
                    <?php endforeach ?>
                </dl>
            </section>
        <?php endforeach ?>
    </section>
    <?php if ($editable): ?>
        <section id="policy-editor" class="card org-editor" data-record-editor tabindex="-1">
            <h2><?= esc($policies[$policy]) ?> · <?= esc(display_date($date)) ?></h2>
            <?= form_open($path . '/' . $policy, ['class' => 'stack'], [
                'revision' => (string) ($revision['id'] ?? 0), 'effective_date' => $date,
            ]) ?>
                <p class="muted">Blank limits inherit leave defaults. Zero removes the request limit or disables floating holidays.</p>
                <div class="field-pair">
                    <label>Maximum days per request<input type="number" name="max_leave_days" min="0" max="366" value="<?= esc((string) ($settings['max_leave_days'] ?? ''), 'attr') ?>"></label>
                    <label>Floating holidays per year<input type="number" name="floating_holiday_limit" min="0" max="366" value="<?= esc((string) ($settings['floating_holiday_limit'] ?? ''), 'attr') ?>"></label>
                </div>
                <p class="muted">Not eligible blocks requests and credits. Probation limits requests only. An annual grant applies once, including midyear assignments without a prior opening or accrual. Monthly credits follow completed months. Posted balances are preserved.</p>
                <?php foreach ($rows as $row): ?>
                    <fieldset class="stack">
                        <legend><?= esc($row['name']) ?></legend>
                        <div class="field-pair">
                            <?php foreach ($row['fields'] as $field): ?>
                                <label><?= esc($field['label']) ?>
                                    <select name="types[<?= (int) $row['id'] ?>][<?= esc($field['kind'], 'attr') ?>]" required>
                                        <?php foreach ($field['options'] as $key => $text): ?>
                                            <option value="<?= esc($key, 'attr') ?>"<?= $field['mode'] === $key ? ' selected' : '' ?>><?= esc($text) ?></option>
                                        <?php endforeach ?>
                                    </select>
                                </label>
                            <?php endforeach ?>
                        </div>
                        <?php if ($row['tracked']): ?>
                            <div class="field-pair">
                                <?php foreach ($row['fields'] as $field): ?>
                                    <?php if ($field['balance']): ?>
                                        <label><?= $field['kind'] === 'carry' ? 'Cap in days (if capped)' : 'Days per year or month' ?>
                                            <input type="number" min="0.5" max="366" step="0.5" name="types[<?= (int) $row['id'] ?>][<?= esc($field['kind'], 'attr') ?>_days]" value="<?= esc($field['days'], 'attr') ?>">
                                        </label>
                                    <?php endif ?>
                                <?php endforeach ?>
                            </div>
                        <?php endif ?>
                    </fieldset>
                <?php endforeach ?>
                <label>Reason for change<textarea name="reason" required maxlength="500"></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit">Save policy rules</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endif ?>

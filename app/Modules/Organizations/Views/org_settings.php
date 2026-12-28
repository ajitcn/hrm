<div class="organization-settings-layout">
    <div class="stack">
        <?= form_open($action, ['class' => 'organization-settings-form']) ?>
            <fieldset class="organization-settings-fields"<?= $canUpdate ? '' : ' disabled' ?>>
                <section class="card record-panel">
                    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Organization defaults', 'icon' => 'building']], ['saveData' => false]) ?>
                    <div class="field-pair">
                        <label>Default time zone
                            <input name="timezone" list="organization-timezones" value="<?= esc($org['timezone'], 'attr') ?>" required>
                            <datalist id="organization-timezones">
                                <?php foreach ($timezoneOptions as $timezone): ?>
                                    <option value="<?= esc($timezone, 'attr') ?>"></option>
                                <?php endforeach ?>
                            </datalist>
                            <small class="muted">Used for new branches.</small>
                        </label>
                        <label>Employee number prefix
                            <input name="employee_number_prefix" value="<?= esc($org['employee_number_prefix'], 'attr') ?>" maxlength="12" placeholder="NR-">
                            <small class="muted">Applied when assigning or changing an employee number.</small>
                        </label>
                    </div>
                </section>

                <section class="card record-panel">
                    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Employment options', 'icon' => 'people']], ['saveData' => false]) ?>
                    <div class="organization-settings-employment field-pair">
                        <section class="stack">
                            <h3><?= esc(workspace_text('Weekly contracted hours')) ?></h3>
                            <label>Default hours
                                <input name="default_contracted_hours" type="number" min="0" max="168" step="0.01" value="<?= esc($defaultContractedHours, 'attr') ?>">
                                <small class="muted">Preselected for new employees and used for imports.</small>
                            </label>
                            <?= view('App\Modules\Organizations\Views\org_settings_option_list', ['settingsList' => [
                                'field' => 'contracted_hours_options',
                                'label' => 'Additional hours',
                                'itemLabel' => 'Hours option',
                                'addLabel' => 'Add hours option',
                                'emptyLabel' => 'No additional hours configured.',
                                'value' => $contractedHoursOptions,
                                'length' => 500,
                                'numeric' => true,
                            ]], ['saveData' => false]) ?>
                        </section>
                        <section class="stack">
                            <h3><?= esc(workspace_text('Employment types')) ?></h3>
                            <?= view('App\Modules\Organizations\Views\org_settings_option_list', ['settingsList' => [
                                'field' => 'employment_type_options',
                                'label' => 'Available types',
                                'itemLabel' => 'Employment type',
                                'addLabel' => 'Add employment type',
                                'emptyLabel' => 'Saving an empty list restores the standard types.',
                                'value' => $employmentTypeOptions,
                                'length' => 1100,
                                'numeric' => false,
                            ]], ['saveData' => false]) ?>
                        </section>
                    </div>
                </section>
                <?php if ($canUpdate): ?><div class="organization-settings-submit">
                    <button type="submit"><?= esc(workspace_text('Save settings')) ?></button>
                </div><?php endif ?>
            </fieldset>
        <?= form_close() ?>

        <?php if ($canManageLeave): ?>
            <section class="card record-panel">
                <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'New employee leave balances', 'icon' => 'calendar']], ['saveData' => false]) ?>
                <?php if ($openingFields === []): ?>
                    <p>Add a balance-tracked leave type to set opening days.</p>
                <?php else: ?>
                    <?= form_open($leaveSetupPath, ['class' => 'stack'], ['action' => 'opening', 'return_view' => 'settings']) ?>
                        <p class="muted field-help">Set opening days in whole or half days. These values prefill onboarding and are credited once when the account is linked. Leave a field blank if it has no default.</p>
                        <div class="field-pair">
                            <?php foreach ($openingFields as $field): ?>
                                <label><?= esc($field['name']) ?> · Days
                                    <input name="opening_defaults[<?= (int) $field['id'] ?>]" type="number" min="0" max="999.5"
                                        step="0.5" value="<?= esc($field['days'], 'attr') ?>">
                                </label>
                            <?php endforeach ?>
                        </div>
                        <button type="submit">Save opening leave defaults</button>
                    <?= form_close() ?>
                <?php endif ?>
                <?php if ($openingFields === []): ?>
                    <a href="<?= esc(site_url($leaveSetupPath), 'attr') ?>">Manage leave types</a>
                <?php endif ?>
            </section>
        <?php endif ?>

        <?php if ($leaveRenewal !== null): ?>
            <?= view('components/record_collection', ['collection' => $leaveRenewal['collection'] + [
                'filters' => view('components/record_actions', [
                    'actions' => $leaveRenewal['actions'], 'recordName' => 'leave settings',
                ], ['saveData' => false]),
            ]], ['saveData' => false]) ?>
        <?php endif ?>

    </div>
    <?php if (! empty($settingsNavigation['sections'])): ?>
        <?= view('App\Modules\Organizations\Views\settings_shortcuts', ['sections' => $settingsNavigation['sections']], ['saveData' => false]) ?>
    <?php endif ?>
</div>

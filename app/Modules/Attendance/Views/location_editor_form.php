<?php $showSetupGuidance = $row['showSetupGuidance'] ?? false ?>
<section class="card org-editor" id="<?= esc($row['editor'], 'attr') ?>" data-record-editor data-attendance-location-editor tabindex="-1">
    <h2>
        <?= esc($title) ?>
        <?php if (isset($subject)): ?>
            <small><?= esc($subject) ?></small>
        <?php endif ?>
    </h2>
    <?= form_open($path, [
        'class' => 'attendance-location-form' . ($showSetupGuidance ? ' attendance-location-create' : ''),
    ], $hiddenFields ?? []) ?>
        <div class="attendance-location-form-body">
            <div class="attendance-location-editor-layout">
                <div class="attendance-location-map-panel">
                    <?= view('App\Modules\Attendance\Views\location_map_fields', compact('row', 'initialCentre', 'map', 'mapSearch', 'mapDetailZoom') + [
                        'chooseRadius' => false, 'mapLegend' => 'Map and pin',
                        'compactMapControls' => true, 'showSetupGuidance' => $showSetupGuidance,
                    ], ['saveData' => false]) ?>
                </div>
                <section class="attendance-location-settings" aria-label="Location settings">
                    <h3><?= $showSetupGuidance ? 'Attendance settings' : 'Location details' ?></h3>
                    <?php if (isset($row['pinSubtitle'])): ?>
                        <?= view('App\Modules\Attendance\Views\location_pin_subtitle', ['row' => $row['pinSubtitle']], ['saveData' => false]) ?>
                    <?php elseif (! empty($row['branchAddress'])): ?>
                        <p class="muted field-help"><?= nl2br(esc($row['branchAddress'])) ?></p>
                    <?php endif ?>
                    <?php if (isset($row['branchMapUrl'])): ?>
                        <a href="<?= esc($row['branchMapUrl'], 'attr') ?>" target="_blank" rel="noopener noreferrer">Open branch in Google Maps</a>
                    <?php endif ?>
                    <?php if ($formKind === 'request'): ?>
                        <p class="muted field-help">Mark the spot where you work and send it to HR for approval.</p>
                    <?php endif ?>
                    <?php if ($formKind === 'employee' || $formKind === 'request'): ?>
                        <label>Location name
                            <input name="label" maxlength="80" placeholder="<?= $showSetupGuidance ? 'e.g. Home office' : 'Home office' ?>"
                                value="<?= esc($row['label'], 'attr') ?>" required>
                        </label>
                    <?php endif ?>
                    <?php if ($formKind === 'employee' || $formKind === 'review'): ?>
                        <label>Address (optional)
                            <input name="address" maxlength="<?= \App\Modules\Attendance\Services\EmployeeAttendanceLocations::ADDRESS_LIMIT ?>"
                                value="<?= esc($row['address'] ?? '', 'attr') ?>" data-location-address
                                aria-describedby="<?= esc($row['editor'] . '-address-help', 'attr') ?>">
                            <small id="<?= esc($row['editor'] . '-address-help', 'attr') ?>" class="muted field-help">
                                <?= $showSetupGuidance ? 'Selecting a saved branch fills this field when it is blank.' : 'Shown on this saved location.' ?>
                            </small>
                        </label>
                    <?php endif ?>
                    <?php if ($formKind === 'employee' && ! $showSetupGuidance): ?>
                        <label><?= esc(workspace_text('Status')) ?>
                            <select name="enabled">
                                <option value="1"<?= $row['enabled'] ? ' selected' : '' ?>>Enabled</option>
                                <option value="0"<?= $row['enabled'] ? '' : ' selected' ?>>Off</option>
                            </select>
                        </label>
                    <?php elseif ($formKind === 'branch'): ?>
                        <label><?= esc(workspace_text('Location check')) ?>
                            <select name="enabled">
                                <option value="0"<?= $row['enabled'] ? '' : ' selected' ?>>Off</option>
                                <option value="1"<?= $row['enabled'] ? ' selected' : '' ?>>Required at Tap In and Tap Out</option>
                            </select>
                        </label>
                        <p class="muted field-help">With location check Off, you can save a pin without setting a radius.</p>
                    <?php elseif ($formKind === 'review'): ?>
                        <?php if (isset($reviewContext)): ?>
                            <p class="attendance-location-context"><strong><?= esc($reviewContext['reference']) ?></strong>
                                <span>Submitted <time datetime="<?= esc($reviewContext['submitted']['date'], 'attr') ?>"><?= esc($reviewContext['submitted']['dateLabel']) ?></time></span>
                            </p>
                        <?php endif ?>
                        <p class="muted field-help">Confirm the submitted pin and choose a radius before approving.</p>
                    <?php endif ?>
                    <?php if ($formKind !== 'request'): ?>
                        <div class="attendance-location-radius-settings">
                            <?= view('App\Modules\Attendance\Views\location_radius_fields', [
                                'radius' => $row['radius'], 'radiusPresets' => $row['radiusPresets'], 'showSetupGuidance' => $showSetupGuidance,
                                'helpId' => $row['editor'] . '-radius-help',
                            ], ['saveData' => false]) ?>
                        </div>
                    <?php endif ?>
                    <?php if ($formKind !== 'branch' && ! $showSetupGuidance): ?>
                        <details class="attendance-location-schedule"<?= $row['starts_on'] !== null || $row['ends_on'] !== null ? ' open' : '' ?>>
                            <summary><?= esc(workspace_text('Temporary dates')) ?> <span><?= esc(workspace_text('Optional')) ?></span></summary>
                            <?= view('App\Modules\Attendance\Views\location_period_fields', compact('row'), ['saveData' => false]) ?>
                        </details>
                    <?php endif ?>
                    <?php if ($formKind !== 'request'): ?>
                        <label><?= $formKind === 'review' ? 'Review reason' : 'Reason' ?>
                            <input name="reason" maxlength="200"
                                <?php if ($showSetupGuidance): ?>placeholder="e.g. Approved remote work"
                                <?php elseif ($formKind === 'employee'): ?>placeholder="Why is this location needed?"<?php endif ?> required>
                        </label>
                    <?php endif ?>
                    <?php if ($showSetupGuidance): ?>
                        <details class="attendance-location-schedule attendance-location-availability">
                            <summary><?= esc(workspace_text('Availability')) ?> <span data-location-availability-status>Active · Ongoing</span></summary>
                            <div class="attendance-location-option-body">
                                <label><?= esc(workspace_text('Attendance use')) ?>
                                    <select name="enabled">
                                        <option value="1"<?= $row['enabled'] ? ' selected' : '' ?>>Allow Tap In and Tap Out</option>
                                        <option value="0"<?= $row['enabled'] ? '' : ' selected' ?>>Save as disabled</option>
                                    </select>
                                </label>
                                <?= view('App\Modules\Attendance\Views\location_period_fields', compact('row'), ['saveData' => false]) ?>
                            </div>
                        </details>
                    <?php endif ?>
                </section>
            </div>
        </div>
        <footer class="attendance-location-actions">
            <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
            <?php if ($formKind === 'review'): ?>
                <button type="submit" name="decision" value="approved"><?= esc(workspace_text('Approve location')) ?></button>
                <button type="submit" name="decision" value="declined" class="quiet"><?= esc(workspace_text('Decline')) ?></button>
            <?php elseif ($formKind === 'request'): ?>
                <button type="submit"><?= esc(workspace_text('Send for approval')) ?></button>
            <?php elseif ($showSetupGuidance): ?>
                <button type="submit"><?= esc(workspace_text('Save employee location')) ?></button>
            <?php else: ?>
                <button type="submit"><?= $formKind === 'branch' ? 'Save attendance location' : 'Save location' ?></button>
            <?php endif ?>
        </footer>
    <?= form_close() ?>
</section>

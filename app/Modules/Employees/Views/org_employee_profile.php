<div class="employee-profile" data-employee-profile>
    <div class="employee-profile-tabs" role="tablist" aria-label="Employee details" data-profile-tabs hidden>
        <?php foreach ($profileDetails['tabs'] as $key => $tab): ?>
            <button type="button" role="tab" id="<?= esc($profileDialogId . '-tab-' . $key, 'attr') ?>"
                aria-controls="<?= esc($profileDialogId . '-panel-' . $key, 'attr') ?>">
                <?= view('components/icon', ['icon' => $tab['icon']], ['saveData' => false]) ?>
                <?= esc($tab['label']) ?>
            </button>
        <?php endforeach ?>
    </div>

    <div class="employee-profile-content" data-profile-tab-content>
        <?php foreach ($profileDetails['tabs'] as $key => $tab): ?>
            <div class="employee-profile-grid" id="<?= esc($profileDialogId . '-panel-' . $key, 'attr') ?>">
                <?php if ($key === 'attendance' && isset($leaveProfile)): ?>
                    <?= view(
                        $leaveProfile['draft'] ? 'App\Modules\Employees\Views\employee_profile_opening_leave' : 'App\Modules\Employees\Views\employee_profile_leave',
                        ['leaveProfile' => $leaveProfile], ['saveData' => false],
                    ) ?>
                <?php endif ?>
                <?php foreach ($tab['sections'] as $heading => $fields): ?>
                    <section class="employee-profile-section">
                        <header>
                            <?= view('components/icon', ['icon' => $profileDetails['sectionIcons'][$heading]], ['saveData' => false]) ?>
                            <h3><?= esc($heading) ?></h3>
                        </header>
                        <dl>
                            <?php foreach ($fields as $label => $value): ?>
                                <div<?= in_array($label, ['Current address', 'Current assignments', 'Upcoming assignments', 'Attendance notes', 'Leave notes'], true) ? ' class="employee-profile-wide-field"' : '' ?>>
                                    <dt><?= esc($label) ?></dt>
                                    <?php if ($value === '' || $value === '—'): ?>
                                        <dd class="employee-profile-unrecorded">Not recorded</dd>
                                    <?php else: ?>
                                        <dd><?= esc($value) ?></dd>
                                    <?php endif ?>
                                    <?php if (isset($jobLinks[$label])): ?>
                                        <dd><a href="#quick-job" data-editor-trigger data-quick-field="<?= esc($jobLinks[$label], 'attr') ?>">Edit</a></dd>
                                    <?php endif ?>
                                </div>
                            <?php endforeach ?>
                        </dl>
                        <?php if ($heading === 'Compensation' && isset($salaryAction)): ?>
                            <?= view('components/record_action', ['recordAction' => $salaryAction], ['saveData' => false]) ?>
                        <?php endif ?>
                    </section>
                <?php endforeach ?>
                <?php if ($key === 'onboarding'): ?>
                    <section class="employee-profile-section">
                        <header>
                            <?= view('components/icon', ['icon' => 'audit'], ['saveData' => false]) ?>
                            <h3>Onboarding tasks</h3>
                        </header>
                        <?php if ($profileDetails['tasks'] === []): ?>
                            <p class="muted">No tasks recorded.</p>
                        <?php else: ?>
                            <div class="employee-profile-task-progress">
                                <span><?= (int) $profileDetails['completedTaskCount'] ?> of <?= (int) $profileDetails['taskCount'] ?> complete</span>
                                <progress aria-label="Onboarding tasks completed" value="<?= (int) $profileDetails['completedTaskCount'] ?>" max="<?= (int) $profileDetails['taskCount'] ?>"></progress>
                            </div>
                            <ul class="employee-profile-tasks">
                                <?php foreach ($profileDetails['tasks'] as $task): ?>
                                    <li>
                                        <span><?= esc($task['label']) ?></span>
                                        <span class="badge <?= $task['complete'] ? 'status-active' : 'badge-neutral' ?>"><?= $task['complete'] ? 'Complete' : 'Open' ?></span>
                                    </li>
                                <?php endforeach ?>
                            </ul>
                        <?php endif ?>
                    </section>
                <?php endif ?>
            </div>
        <?php endforeach ?>
    </div>
</div>

<section class="employee-profile-section employee-profile-leave">
    <?= view('App\Modules\Employees\Views\employee_profile_leave_summary', ['leaveProfile' => $leaveProfile], ['saveData' => false]) ?>
    <?php if ($leaveProfile['rows'] === []): ?>
        <p class="muted">No leave types to show.</p>
    <?php else: ?>
        <ul class="employee-profile-leave-types" aria-label="Breakdown by leave type">
            <?php foreach ($leaveProfile['rows'] as $row): ?>
                <li>
                    <div class="employee-profile-leave-heading">
                        <h4><?= esc($row['name']) ?></h4>
                        <?php if ($row['archived']): ?><span class="badge badge-neutral">Archived</span><?php endif ?>
                        <?php if (! $row['tracked']): ?><span class="badge badge-neutral">Balance not tracked</span><?php endif ?>
                    </div>
                    <dl>
                        <?php foreach ($row['metrics'] as $metric): ?>
                            <div data-leave-tone="<?= esc($metric['tone'] ?? '', 'attr') ?>">
                                <dt><?= esc($metric['label']) ?></dt>
                                <dd><?= esc($metric['value']) ?></dd>
                            </div>
                        <?php endforeach ?>
                    </dl>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>

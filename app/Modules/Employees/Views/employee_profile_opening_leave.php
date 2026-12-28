<section class="employee-profile-section employee-opening-leave">
    <?= view('App\Modules\Employees\Views\employee_profile_leave_summary', ['leaveProfile' => $leaveProfile], ['saveData' => false]) ?>
    <?php if ($leaveProfile['rows'] === []): ?>
        <p class="muted">There are no balance-tracked leave types for this employee.</p>
    <?php else: ?>
        <dl class="employee-opening-leave-list" aria-label="Planned credit by leave type">
            <?php foreach ($leaveProfile['rows'] as $row): ?>
                <div>
                    <dt>
                        <?= esc($row['name']) ?>
                        <?php if ($row['archived']): ?><span class="badge badge-neutral">Archived · excluded</span><?php endif ?>
                    </dt>
                    <dd class="badge <?= $row['willCredit'] ? 'status-active' : 'badge-neutral' ?>">
                        <?= esc($row['days'] ?? 'Not set') ?>
                    </dd>
                </div>
            <?php endforeach ?>
        </dl>
    <?php endif ?>
</section>

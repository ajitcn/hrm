<div class="org-page-grid">
<?= view('App\Modules\Employees\Views\employee_form_lists', [], ['saveData' => false]) ?>
<?= view('App\Modules\Employees\Views\employee_invitation_code', [], ['saveData' => false]) ?>
<?= view('components/record_queue_links', [
    'links' => $statusLinks, 'label' => 'Employees by status',
], ['saveData' => false]) ?>
<section class="card org-records record-panel employee-directory" aria-labelledby="employee-directory-heading"
    data-org-record-list="employees" data-org-default-view="cards">
    <?php ob_start(); ?>
        <?= form_open($action, ['method' => 'get', 'role' => 'search', 'aria-label' => 'Search employee directory', 'class' => 'employee-directory-search']) ?>
            <?php foreach ($searchFilters as $key => $value): ?>
                <input type="hidden" name="<?= esc($key, 'attr') ?>" value="<?= esc($value, 'attr') ?>">
            <?php endforeach ?>
            <input type="search" name="q" aria-label="Search employees" value="<?= esc($filters['q'], 'attr') ?>"
                maxlength="120" placeholder="Name, employee number, or email">
            <button type="submit" class="quiet" aria-label="Search directory" title="Search directory">
                <?= view('components/icon', ['icon' => 'search'], ['saveData' => false]) ?>
            </button>
        <?= form_close() ?>
        <?php if ($canManageEmployees): ?>
            <?= view('components/record_action', ['recordAction' => [
                'label' => 'Import Excel', 'href' => site_url($action . '/import'), 'icon' => 'file', 'quiet' => true,
            ]], ['saveData' => false]) ?>
        <?php endif ?>
        <?php if ($directory !== []): ?><?= view('components/record_view_controls', [], ['saveData' => false]) ?><?php endif ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', compact('activeFilterCount') + ['context' => ''], ['saveData' => false]) ?>
            <?= view('App\Modules\Employees\Views\org_employee_filters', compact('action', 'filters', 'filterOptions', 'hasFilters'), ['saveData' => false]) ?>
        </details>
    <?php $controls = ob_get_clean(); ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Employee directory', 'headingId' => 'employee-directory-heading',
        'meta' => 'Showing ' . count($directory) . ' of ' . $directoryTotal . ' employees', 'controls' => $controls,
    ]], ['saveData' => false]) ?>
    <?php if ($filterChips !== []): ?>
        <ul class="employee-directory-filters" aria-label="Applied filters">
            <?php foreach ($filterChips as $chip): ?>
                <li>
                    <a href="<?= esc($chip['url'], 'attr') ?>" aria-label="<?= esc('Remove ' . $chip['label'] . ' filter for ' . $chip['value'], 'attr') ?>">
                        <span><?= esc($chip['label']) ?> <strong><?= esc($chip['value']) ?></strong></span>
                        <span aria-hidden="true">×</span>
                    </a>
                </li>
            <?php endforeach ?>
            <li><a class="employee-clear-filters" href="<?= esc(site_url($action), 'attr') ?>">Clear all</a></li>
        </ul>
    <?php endif ?>
    <?php if ($directory === []): ?>
        <div class="employee-directory-empty">
            <?= view('components/icon', ['icon' => $hasFilters ? 'search' : 'people'], ['saveData' => false]) ?>
            <p><?= $hasFilters ? 'No employees match these filters.' : 'No employee records yet.' ?></p>
            <?php if ($hasFilters): ?>
                <a href="<?= esc(site_url($action), 'attr') ?>">Clear filters</a>
            <?php endif ?>
        </div>
    <?php else: ?>
        <ul class="org-record-items employee-card-grid" data-record-cards>
            <?php foreach ($directory as $row): ?>
                <li class="employee-card" data-org-record data-org-record-status="<?= esc($row['status'], 'attr') ?>">
                    <div class="employee-card-portrait">
                        <img src="<?= esc($row['photoUrl'], 'attr') ?>" alt="" width="96" height="120" loading="lazy" decoding="async"
                            <?= $row['hasPhoto'] ? '' : 'class="employee-card-placeholder"' ?>>
                    </div>
                    <div class="employee-card-content">
                        <div class="employee-card-header">
                            <?= view('App\Modules\Employees\Views\org_employee_identity', $row + ['showEmailIcon' => true], ['saveData' => false]) ?>
                            <?= view('App\Modules\Employees\Views\org_employee_actions', $row + ['layout' => 'cards'], ['saveData' => false]) ?>
                        </div>
                        <div class="employee-card-team">
                            <?= view('App\Modules\Employees\Views\org_employee_team', $row + ['showReportingLine' => true], ['saveData' => false]) ?>
                        </div>
                        <footer class="employee-card-footer">
                            <?= view('App\Modules\Employees\Views\org_employee_status', $row, ['saveData' => false]) ?>
                            <?= view('App\Modules\Employees\Views\org_employee_service', $row + ['compactService' => true], ['saveData' => false]) ?>
                        </footer>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
        <div class="table-wrap employee-table-wrap" data-record-table role="region" aria-label="Employee directory table" tabindex="0" hidden>
            <table class="employee-table" role="table" aria-label="Employee directory">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader"><?= esc(workspace_text('Employee')) ?></th>
                        <th scope="col" role="columnheader"><?= esc(workspace_text('Team')) ?></th>
                        <th scope="col" role="columnheader"><?= esc(workspace_text('Length of service')) ?></th>
                        <th scope="col" role="columnheader"><?= esc(workspace_text('Status')) ?></th>
                        <th scope="col" role="columnheader"><?= esc(workspace_text('Actions')) ?></th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php foreach ($directory as $row): ?>
                        <tr role="row">
                            <th scope="row" role="rowheader">
                                <?= view('App\Modules\Employees\Views\org_employee_identity', $row, ['saveData' => false]) ?>
                            </th>
                            <td role="cell" data-column="Team"><?= view('App\Modules\Employees\Views\org_employee_team', $row + ['showReportingLine' => true], ['saveData' => false]) ?></td>
                            <td role="cell" data-column="Length of service"><?= view('App\Modules\Employees\Views\org_employee_service', $row, ['saveData' => false]) ?></td>
                            <td role="cell" data-column="Status"><?= view('App\Modules\Employees\Views\org_employee_status', $row, ['saveData' => false]) ?></td>
                            <td role="cell" class="record-action-column"><?= view('App\Modules\Employees\Views\org_employee_actions', $row + ['layout' => 'list'], ['saveData' => false]) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>
<?php if ($canCreateEmployee): ?>
<section class="card org-editor" id="record-form" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Add employee')) ?></h2>
    <?php if (! $hasActiveBranches): ?>
        <p class="muted">Create an active branch before adding an employee.</p>
    <?php else: ?>
        <?= view('App\Modules\Employees\Views\org_employee_form', $formData + [
            'employee' => [], 'editingDraft' => false, 'pendingInvitation' => false, 'startingSalary' => [], 'probationTermsLocked' => false,
        ], ['saveData' => false]) ?>
    <?php endif ?>
</section>
<?php endif ?>
</div>


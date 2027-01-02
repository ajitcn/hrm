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
            <?php if ($canCreateEmployee && $hasActiveBranches): ?>
                <a class="button quiet" href="#quick-draft" data-editor-trigger>Quick add</a>
            <?php endif ?>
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
<?php if (! empty($transferEditor)): ?>
    <section class="card org-editor" id="home-branch" data-record-editor tabindex="-1">
        <h2>Change home branch</h2>
        <?= form_open($transferEditor['path'], ['class' => 'stack'], $transferEditor['hidden']) ?>
            <input type="hidden" name="employee_ids[]" value="<?= (int) ($transferEditor['selected']['id'] ?? 0) ?>">
            <input type="hidden" name="source_branch" value="<?= (int) ($transferEditor['selected']['source'] ?? 0) ?>">
            <p><strong data-transfer-name><?= esc($transferEditor['selected']['name'] ?? '') ?></strong><br>
                Current home branch · <span data-transfer-current><?= esc($transferEditor['selected']['branch'] ?? '') ?></span></p>
            <label>New home branch
                <select name="branch_id" required>
                    <option value="">Choose a branch</option>
                    <?php foreach ($transferEditor['options'] as $branchId => $name): ?>
                        <option value="<?= (int) $branchId ?>"<?= $branchId === ($transferEditor['selected']['source'] ?? null) ? ' disabled' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Reason for transfer<input name="reason" maxlength="200" required></label>
            <small>Effective today after confirmation. This changes the employee’s home branch and associated branch access.</small>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit">Review transfer</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canCreateEmployee): ?>
<?php if ($canManageEmployees && $hasActiveBranches): ?>
<section class="card org-editor" id="quick-draft" data-record-editor tabindex="-1">
    <h2>Start employee record</h2>
    <p class="muted">Save a draft now. Complete the employee details before sending an invitation.</p>
    <?= form_open($action, ['class' => 'stack']) ?>
        <label>Full name<input name="name" required maxlength="120" autocomplete="off"></label>
        <label>Work email<input name="email" type="email" required maxlength="254" autocomplete="off"></label>
        <?php if ($formData['templates']): ?>
            <label>Copy branch, department and designation from
                <select data-job-template>
                    <option value="">Start without a template</option>
                    <?php foreach ($formData['templates'] as $template): ?>
                        <option value="<?= esc($template['fields'], 'attr') ?>"><?= esc($template['label']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>
        <label>Home branch<select name="branch_id" required>
            <option value="">Choose a branch</option>
            <?php foreach ($formData['draftBranches'] as $branch): ?>
                <option value="<?= (int) $branch['id'] ?>"><?= esc($branch['name']) ?></option>
            <?php endforeach ?>
        </select></label>
        <?php foreach (['department' => 'Department', 'designation' => 'Designation'] as $kind => $label): ?>
            <label><?= esc($label) ?><select name="<?= esc($kind, 'attr') ?>_id">
                <option value="">Unassigned</option>
                <?php foreach ($formData['catalog'] as $item): if ($item['kind'] !== $kind) continue; ?>
                    <option value="<?= (int) $item['id'] ?>"><?= esc($item['name']) ?></option>
                <?php endforeach ?>
            </select></label>
        <?php endforeach ?>
        <button type="submit">Save draft</button>
    <?= form_close() ?>
</section>
<?php endif ?>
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


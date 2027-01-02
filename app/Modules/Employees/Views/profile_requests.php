<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <section class="card record-panel profile-request-panel" aria-labelledby="profile-request-heading">
        <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', [
                'activeFilterCount' => $requests['activeFilterCount'], 'context' => '',
            ], ['saveData' => false]) ?>
            <?= form_open($url, ['method' => 'get', 'aria-label' => 'Filter profile requests']) ?>
                <label>Status
                    <select name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($requests['options'] as $key => $status): ?>
                            <option value="<?= esc($key, 'attr') ?>"<?= $key === $requests['status'] ? ' selected' : '' ?>>
                                <?= esc($status['label']) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
                <div class="workspace-actions">
                    <button type="submit">Apply filters</button>
                    <?php if ($requests['activeFilterCount'] > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url($url), 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Request history', 'headingId' => 'profile-request-heading',
            'meta' => 'Showing ' . $requests['shown'] . ' of ' . $requests['total'] . ' requests',
            'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>

        <?php if ($requests['rows'] === []): ?>
            <div class="employee-directory-empty">
                <?= view('components/icon', ['icon' => 'profile'], ['saveData' => false]) ?>
                <p><?= $requests['total'] === 0 ? 'No profile requests yet.' : 'No profile requests match this status.' ?></p>
                <?php if ($requests['activeFilterCount'] > 0): ?>
                    <a href="<?= esc(site_url($url), 'attr') ?>">Clear filter</a>
                <?php endif ?>
            </div>
        <?php else: ?>
            <ol class="profile-request-list">
                <?php foreach ($requests['rows'] as $row): ?>
                    <li class="profile-request-card" id="<?= esc($row['anchor'], 'attr') ?>" tabindex="-1">
                        <div class="profile-request-header">
                            <div>
                                <h3>Request #<?= $row['id'] ?></h3>
                                <p>
                                    Submitted <time datetime="<?= esc($row['submitted']['iso'], 'attr') ?>"><?= esc($row['submitted']['label']) ?></time>
                                    <?php if ($row['reviewed'] !== null): ?>
                                        <span>Reviewed <time datetime="<?= esc($row['reviewed']['iso'], 'attr') ?>"><?= esc($row['reviewed']['label']) ?></time></span>
                                    <?php endif ?>
                                </p>
                            </div>
                            <span class="badge employee-status-badge" data-status-tone="<?= esc($row['status']['tone'], 'attr') ?>">
                                <?= esc($row['status']['label']) ?>
                            </span>
                            <?php if ($row['canReview']): ?>
                                <?= view('components/record_action', ['recordAction' => [
                                    'label' => 'Review request', 'href' => '#' . $row['editor'], 'icon' => 'audit', 'editor' => true,
                                    'ariaLabel' => 'Review request #' . $row['id'],
                                ]], ['saveData' => false]) ?>
                            <?php endif ?>
                        </div>
                        <?= view('App\Modules\Employees\Views\profile_request_comparison', ['fields' => $row['fields']], ['saveData' => false]) ?>
                    </li>
                <?php endforeach ?>
            </ol>
        <?php endif ?>
    </section>
</div>

<?php foreach ($requests['rows'] as $row): ?>
    <?php if ($row['canReview']): ?>
        <section class="card org-editor" id="<?= esc($row['editor'], 'attr') ?>" data-record-editor tabindex="-1">
            <h2>Review request #<?= $row['id'] ?></h2>
            <?= form_open($url, ['class' => 'stack'], ['request_id' => (string) $row['id']]) ?>
                <?php if ($row['stale']): ?>
                    <p class="profile-request-notice">The profile changed after this request was submitted. Reject it and ask the employee to submit it again.</p>
                <?php else: ?>
                    <p class="muted">Approval applies the requested values to the employee profile.</p>
                <?php endif ?>
                <?= view('App\Modules\Employees\Views\profile_request_comparison', ['fields' => $row['fields']], ['saveData' => false]) ?>
                <label>Reason (required to reject)<input name="reason" maxlength="200"></label>
                <div class="workspace-actions">
                    <button name="decision" value="approved" type="submit">Approve changes</button>
                    <button name="decision" value="rejected" type="submit" class="quiet">Reject request</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endforeach ?>

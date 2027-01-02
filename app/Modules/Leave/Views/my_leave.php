<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My leave')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Check your leave balances, request time off, and see your branch holidays.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
<div class="workspace-actions" data-page-action-group>
    <?php if ($types !== []): ?>
        <?= view('components/record_action', ['recordAction' => ['label' => 'Request leave', 'href' => '#request-leave', 'icon' => 'plus', 'editor' => true]], ['saveData' => false]) ?>
    <?php endif ?>
    <?= view('components/action_popup', ['actions' => [
        ['label' => 'My floating holidays', 'href' => site_url('my-floating-holidays'), 'icon' => 'calendar'],
        ['label' => 'My attendance', 'href' => site_url('my-attendance'), 'icon' => 'clock'],
    ], 'actionLabel' => workspace_text('More actions')], ['saveData' => false]) ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<div class="self-leave">
    <?php if ($types !== []): ?>
        <section class="card org-editor" id="request-leave" data-record-editor tabindex="-1">
            <h2><?= esc(workspace_text('Request leave')) ?></h2>
            <details>
                <summary>Available balances for <?= (int) $year ?></summary>
                <?php foreach ($balanceRows as $balance): ?>
                    <p><?= esc($balance['name']) ?> · <?= $balance['available'] === null ? 'No balance required' : esc($balance['available']) . ' days' ?></p>
                <?php endforeach ?>
            </details>
            <p class="muted">Weekly days off and holidays are excluded. Use separate requests for dates in different calendar years.</p>
            <?= form_open('my-leave', ['class' => 'stack'], ['year' => (string) $year, 'request_key' => $key]) ?>
                <label><?= esc(workspace_text('Leave type')) ?><select name="type_id" required>
                    <option value=""><?= esc(workspace_text('Choose a type')) ?></option>
                    <?php foreach ($types as $type): ?><option value="<?= (int) $type['id'] ?>"><?= esc($type['name']) ?></option><?php endforeach ?>
                </select></label>
                <div class="field-pair attendance-review-fields">
                    <label><?= esc(workspace_text('Start date')) ?><input type="text" data-date-picker="date" name="start_date" value="<?= esc($today, 'attr') ?>" required></label>
                    <label><?= esc(workspace_text('End date')) ?><input type="text" data-date-picker="date" name="end_date" value="<?= esc($today, 'attr') ?>" required></label>
                </div>
                <label><?= esc(workspace_text('Leave portion')) ?><select name="portion" required>
                    <?php foreach ($portions as $value => $label): ?><option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
                </select></label>
                <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" maxlength="500" required></textarea></label>
                <button type="submit"><?= esc(workspace_text('Send for review')) ?></button>
            <?= form_close() ?>
        </section>
    <?php endif ?>
    <section class="card record-panel self-leave-balances" aria-labelledby="leave-balances-heading">
        <?php ob_start(); ?>
            <details class="filter-panel">
                <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => (string) $year], ['saveData' => false]) ?>
                <form method="get" action="<?= esc(site_url('my-leave'), 'attr') ?>">
                    <label>Year<input type="number" name="year" min="2000" max="9998" value="<?= $year ?>" required></label>
                    <button type="submit">Show year</button>
                </form>
            </details>
        <?php $controls = ob_get_clean(); ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Leave balances', 'headingId' => 'leave-balances-heading', 'icon' => 'list', 'controls' => $controls,
        ]], ['saveData' => false]) ?>
        <?= view('App\Modules\Leave\Views\balances', compact('balanceRows', 'ledger'), ['saveData' => false]) ?>
        <?php if ($types === [] && $balanceRows !== []): ?>
            <p class="muted">No leave types are currently available to request.</p>
        <?php endif ?>
    </section>
    <section class="card record-panel self-leave-requests" aria-labelledby="leave-history-heading">
        <?php ob_start(); ?>
            <?php if ($focused): ?><a class="button quiet" href="<?= esc(site_url('my-leave'), 'attr') ?>">All recent requests</a><?php endif ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $focused ? 'Selected leave request' : 'My leave requests', 'headingId' => 'leave-history-heading',
            'icon' => 'audit', 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?php if ($leaveRequests === []): ?>
            <p class="empty-state"><?= $focused ? 'This leave request is unavailable.' : 'You have no leave requests yet.' ?></p>
        <?php else: ?>
            <ul class="self-leave-request-list">
                <?php foreach ($leaveRequests as $item): ?>
                    <li id="leave-request-<?= (int) $item['id'] ?>" data-leave-tone="<?= esc($item['statusTone'], 'attr') ?>">
                        <div class="heading-row">
                            <h3><?= esc($item['type_name']) ?></h3>
                            <?= view('components/record_cell', ['recordCell' => ['badge' => $item['statusLabel'], 'tone' => $item['statusTone']]], ['saveData' => false]) ?>
                        </div>
                        <p class="self-leave-request-dates">
                            <?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?>
                            <strong><?= esc($item['rangeLabel']) ?></strong>
                            <span><?= esc($item['durationLabel'] . ' · ' . $item['portionLabel']) ?></span>
                        </p>
                        <?php if ($focused): ?>
                            <h4>Comments</h4>
                            <?php if ($item['reviewNotes'] === []): ?>
                                <p class="muted">No comments yet.</p>
                            <?php else: ?>
                                <dl class="self-correction-notes">
                                    <?php foreach ($item['reviewNotes'] as $label => $note): ?>
                                        <div><dt><?= esc($label) ?></dt><dd><?= esc($note) ?></dd></div>
                                    <?php endforeach ?>
                                </dl>
                            <?php endif ?>
                        <?php endif ?>
                        <?= view('components/record_actions', ['actions' => $item['actions'], 'recordName' => $item['type_name']], ['saveData' => false]) ?>
                        <?php if (! $focused && $item['reviewNotes'] !== []): ?>
                            <?= view('components/request_review_dialog', ['reviewDialog' => [
                                'id' => $item['reviewId'],
                                'title' => 'Leave comments',
                                'context' => $item['type_name'] . ' · ' . $item['rangeLabel'],
                                'notes' => $item['reviewNotes'],
                            ]], ['saveData' => false]) ?>
                        <?php endif ?>
                        <?php if ($item['canCancel']): ?>
                            <section class="card org-editor" id="<?= esc($item['cancelId'], 'attr') ?>" data-record-editor tabindex="-1">
                                <h2><?= esc($item['cancelLabel']) ?></h2>
                                <?= form_open('my-leave', ['class' => 'stack'], ['action' => 'cancel', 'leave_id' => (string) $item['id'], 'year' => (string) $year]) ?>
                                    <p class="muted"><?= esc($item['type_name'] . ' · ' . $item['rangeLabel']) ?></p>
                                    <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="500" required></label>
                                    <button class="quiet" type="submit"><?= $item['status'] === 'pending' ? 'Withdraw request' : 'Send cancellation request' ?></button>
                                <?= form_close() ?>
                            </section>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
    <section class="card record-panel self-leave-calendar" aria-labelledby="my-holidays-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Branch holidays', 'headingId' => 'my-holidays-heading', 'meta' => (string) $year, 'icon' => 'calendar',
        ]], ['saveData' => false]) ?>
        <?php if ($holidays === []): ?>
            <p class="empty-state">No holidays are configured for your branch this year.</p>
        <?php else: ?>
            <ul class="self-leave-holidays">
                <?php foreach ($holidays as $holiday): ?>
                    <li>
                        <strong><?= esc($holiday['name']) ?></strong>
                        <time datetime="<?= esc($holiday['work_date'], 'attr') ?>"><?= esc(display_date($holiday['work_date'])) ?></time>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
</div>
<?= $this->endSection() ?>

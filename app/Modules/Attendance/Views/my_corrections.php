<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Attendance corrections')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Correct missed punches or missing days and track HR decisions.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
<div class="workspace-actions" data-page-action-group>
    <?= view('components/record_action', ['recordAction' => ['label' => 'Request a correction', 'href' => '#correction-form', 'icon' => 'plus', 'editor' => true]], ['saveData' => false]) ?>
    <?= view('components/record_action', ['recordAction' => [
        'label' => 'My attendance', 'href' => site_url('my-attendance'), 'icon' => 'clock', 'quiet' => true,
    ]], ['saveData' => false]) ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<div class="self-corrections">
    <section class="card org-editor self-correction-editor" id="correction-form" data-record-editor tabindex="-1">
        <?php if ($missedCheckout !== null): ?>
            <h2>Tap Out · <?= esc($missedCheckout['dateLabel']) ?></h2>
            <p class="feedback" id="missed-checkout-time-help">
                Tap In was at <?= esc($missedCheckout['timeLabel']) ?> on <?= esc($missedCheckout['dateLabel']) ?>.
                Enter the time you actually finished that day, after Tap In and before midnight. HR will review your request.
            </p>
            <?= form_open('my-attendance/corrections', ['class' => 'stack'], [
                'request_key' => $key,
                'session_id' => $missedCheckout['sessionId'],
                'request_type' => 'missed_tap_out',
            ]) ?>
            <label data-attendance-measure="Tap Out">Actual Tap Out time on <?= esc($missedCheckout['dateLabel']) ?>
                <input type="time" name="out_local" aria-describedby="missed-checkout-time-help"
                    <?php if ($missedCheckout['earliestTime'] !== null): ?>min="<?= esc($missedCheckout['earliestTime'], 'attr') ?>"<?php endif ?> required>
            </label>
        <?php else: ?>
            <h2><?= esc(workspace_text('Request a correction')) ?></h2>
            <?= form_open('my-attendance/corrections', [
                'class' => 'stack', 'data-correction-interval' => '', 'data-open-start' => $openCheckout['start'] ?? '',
            ], ['request_key' => $key]) ?>
                <label>Request type
                    <select name="request_type" required>
                        <option value="">Choose what happened</option>
                        <?php foreach ($requestTypes as $type => $label): ?>
                            <option value="<?= esc($type, 'attr') ?>"><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <div class="field-pair attendance-review-fields">
                    <label class="correction-start-label">Actual start date and time
                        <input type="text" data-date-picker="datetime-local" name="in_local" required>
                    </label>
                    <label data-attendance-measure="Tap Out">Actual end date and time
                        <input type="text" data-date-picker="datetime-local" name="out_local" required>
                    </label>
                </div>
        <?php endif ?>
            <label>Reason<textarea name="reason" rows="3" maxlength="500" placeholder="Briefly explain what happened" required></textarea></label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Send for review')) ?></button>
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
            </div>
        <?= form_close() ?>
    </section>
    <?php if ($checkoutReminder !== null): ?>
        <aside class="card self-correction-reminder" aria-labelledby="correction-reminder-heading">
            <div>
                <h2 id="correction-reminder-heading"><?= esc($checkoutReminder['heading']) ?></h2>
                <p>Tap In on <?= esc($checkoutReminder['date']) ?> at <?= esc($checkoutReminder['time']) ?></p>
            </div>
            <?= view('components/record_action', ['recordAction' => [
                'label' => $checkoutReminder['label'], 'href' => $checkoutReminder['href'], 'icon' => 'clock', 'quiet' => true,
            ]], ['saveData' => false]) ?>
        </aside>
    <?php endif ?>
    <?= view('components/record_queue_links', ['links' => $statusLinks, 'label' => 'Recent correction requests by status'], ['saveData' => false]) ?>
    <section class="card record-panel" aria-labelledby="my-corrections-heading">
        <?php ob_start(); ?>
            <?php if ($focused): ?>
                <?= view('components/record_action', ['recordAction' => [
                    'label' => 'All recent requests', 'href' => site_url('my-attendance/corrections'), 'quiet' => true,
                ]], ['saveData' => false]) ?>
            <?php elseif ($hasRecent): ?>
                <details class="filter-panel">
                    <?= view('components/filter_summary', ['activeFilterCount' => $filterCount], ['saveData' => false]) ?>
                    <form method="get" action="<?= esc(site_url('my-attendance/corrections'), 'attr') ?>" data-record-search>
                        <label>Status
                            <select name="status">
                                <option value="">All statuses</option>
                                <?php foreach ($statuses as $statusKey => $label): ?>
                                    <option value="<?= esc($statusKey, 'attr') ?>" <?= $status === $statusKey ? 'selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <label>Request type
                            <select name="type">
                                <option value="">All types</option>
                                <?php foreach ($requestTypes as $type => $label): ?>
                                    <option value="<?= esc($type, 'attr') ?>"<?= $selectedType === $type ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <button type="submit">Apply filters</button>
                    </form>
                </details>
                <?php if ($filterCount > 0): ?>
                    <a class="button quiet action-button" href="<?= esc(site_url('my-attendance/corrections'), 'attr') ?>">Clear filters</a>
                <?php endif ?>
            <?php endif ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $focused ? 'Selected request' : 'Recent requests', 'headingId' => 'my-corrections-heading', 'controls' => ob_get_clean(),
            'meta' => $focused || ! $hasRecent ? null : $resultLabel,
        ]], ['saveData' => false]) ?>
        <?php if ($requests === []): ?>
            <div class="correction-empty">
                <?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?>
                <?php if ($focused): ?>This correction request is unavailable.
                <?php elseif ($filterCount > 0): ?>No recent requests match these filters.
                <?php else: ?><strong>No corrections yet</strong>Use “Request a correction” to report a missed punch or a missing workday.
                <?php endif ?>
            </div>
        <?php elseif (! $focused): ?>
            <?= view('App\Modules\Attendance\Views\my_correction_list', ['requests' => $requests], ['saveData' => false]) ?>
        <?php else: ?>
            <ul class="self-correction-list">
                <?php foreach ($requests as $request): ?>
                    <li id="correction-request-<?= (int) $request['id'] ?>" class="self-correction-record">
                        <?= view('App\Modules\Attendance\Views\my_correction_detail', ['request' => $request], ['saveData' => false]) ?>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
    <?php if (! $focused): ?>
        <?php foreach ($requests as $request): ?>
            <section class="card org-editor self-correction-editor correction-detail-editor" id="<?= esc($request['detailsId'], 'attr') ?>" data-record-editor tabindex="-1">
                <h2><?= $request['decision_reason'] === null ? 'Correction request' : 'Correction review' ?></h2>
                <?= view('App\Modules\Attendance\Views\my_correction_detail', ['request' => $request], ['saveData' => false]) ?>
            </section>
        <?php endforeach ?>
    <?php endif ?>
</div>
<?= $this->endSection() ?>

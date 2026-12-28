<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My work locations')) ?><?= $this->endSection() ?>
<?php if (! $focused): ?>
    <?= $this->section('page_description') ?>Manage the places you use to Tap In and Tap Out.<?= $this->endSection() ?>
<?php endif ?>
<?= $this->section('page_actions') ?>
<div class="workspace-actions" data-page-action-group>
    <?= view('components/record_action', ['recordAction' => [
        'label' => 'Submit work location', 'href' => '#' . $row['editor'], 'icon' => 'plus', 'editor' => true,
    ]], ['saveData' => false]) ?>
    <?= view('components/action_popup', ['actions' => [[
        'label' => 'My attendance', 'href' => site_url('my-attendance'), 'icon' => 'clock',
    ]], 'actionLabel' => workspace_text('More actions')], ['saveData' => false]) ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<div class="self-work-locations<?= $focused ? ' self-work-locations-focused' : '' ?>">
    <?php if ($focused): ?>
        <?php if ($selectedRequest === null): ?>
            <section class="card record-panel self-work-location-panel" aria-labelledby="selected-location-heading">
                <?= view('components/record_toolbar', ['toolbar' => [
                    'heading' => 'Location request', 'headingId' => 'selected-location-heading', 'icon' => 'pin',
                    'controls' => view('components/record_action', ['recordAction' => $backAction], ['saveData' => false]),
                ]], ['saveData' => false]) ?>
                <p class="empty-state">This location request is unavailable.</p>
            </section>
        <?php else: ?>
            <?= view('App\Modules\Attendance\Views\work_location_detail', ['record' => $selectedRequest, 'backAction' => $backAction], ['saveData' => false]) ?>
        <?php endif ?>
    <?php endif ?>
    <?php if (! $focused): ?>
        <div class="self-work-location-panel">
            <?= view('components/record_collection', ['collection' => $locationCollection + [
                'filters' => view('components/record_search', ['recordSearch' => $locationSearch], ['saveData' => false]),
            ]], ['saveData' => false]) ?>
        </div>
    <?php elseif ($locations !== []): ?>
        <section class="card record-panel self-work-location-panel" aria-labelledby="approved-locations-heading">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => ! empty($selectedRequest['currentLocation']) ? 'Other approved work locations' : 'Approved work locations',
                'headingId' => 'approved-locations-heading', 'icon' => 'pin',
            ]], ['saveData' => false]) ?>
            <?= view('App\Modules\Attendance\Views\work_location_list', ['records' => $locations], ['saveData' => false]) ?>
        </section>
    <?php endif ?>
    <?php if (! $focused && $reviewed !== []): ?>
        <details class="card record-panel self-work-location-history">
            <summary>
                <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                <strong>Past requests and HR decisions</strong>
            </summary>
            <?= view('App\Modules\Attendance\Views\work_location_list', ['records' => $reviewed], ['saveData' => false]) ?>
        </details>
    <?php endif ?>
</div>
<?= view('App\Modules\Attendance\Views\location_editor_form', compact('path', 'row', 'initialCentre', 'map', 'mapSearch') + [
    'formKind' => 'request',
    'title' => 'Submit work location',
    'mapDetailZoom' => 14,
    'hiddenFields' => ['request_key' => $requestKey],
], ['saveData' => false]) ?>
<?= $this->endSection() ?>

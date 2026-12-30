<?php ob_start(); ?>
    <?php if ($focused): ?>
        <a class="button quiet" href="<?= esc($reviewed ? $reviewedUrl : $pendingUrl, 'attr') ?>"><?= $reviewed ? 'All reviewed corrections' : 'Back to queue' ?></a>
    <?php else: ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount], ['saveData' => false]) ?>
            <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter correction requests'], ['view' => $reviewed ? 'reviewed' : 'pending']) ?>
                <label>Employee <input type="search" name="q" value="<?= esc($search, 'attr') ?>" maxlength="120" placeholder="Search by name"></label>
                <label>Request type
                    <select name="request_type">
                        <option value="">All request types</option>
                        <?php foreach ($requestTypes as $type => $label): ?>
                            <option value="<?= esc($type, 'attr') ?>"<?= $requestType === $type ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <div class="workspace-actions">
                    <button type="submit">Apply filters</button>
                    <?php if ($activeFilterCount > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url($path) . ($reviewed ? '?view=reviewed' : ''), 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
    <?php endif ?>
<?php $controls = ob_get_clean(); ?>

<?php ob_start(); ?>
    <nav class="page-tabs attendance-status-tabs" aria-label="Correction queue views">
        <a href="<?= esc($pendingUrl, 'attr') ?>"<?= $reviewed ? '' : ' aria-current="page"' ?>>Awaiting review</a>
        <a href="<?= esc($reviewedUrl, 'attr') ?>"<?= $reviewed ? ' aria-current="page"' : '' ?>>Reviewed</a>
    </nav>
<?php $navigation = ob_get_clean(); ?>

<div class="attendance-review-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => $controls, 'afterToolbar' => $navigation,
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>

<?= view('App\Modules\Attendance\Views\correction_editors', compact('editors', 'reviewed', 'path', 'page', 'search', 'requestType') + [
    'returnFields' => $focused ? ['focused' => '1'] : [],
], ['saveData' => false]) ?>

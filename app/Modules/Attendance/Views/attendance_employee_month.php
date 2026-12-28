<nav class="page-tabs" aria-label="Attendance views">
    <?php foreach ($tabs as $tab): ?>
        <a href="<?= esc($tab['href'], 'attr') ?>"><?= esc($tab['label']) ?></a>
    <?php endforeach ?>
    <a href="<?= esc(site_url($path) . '?' . http_build_query($filters), 'attr') ?>" aria-current="page">Employee verification</a>
</nav>
<section class="card record-panel attendance-verification">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Monthly verification summary',
        'meta' => $periodLabel,
        'icon' => 'audit',
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'Month-end review', 'href' => $monthEndUrl, 'quiet' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <ul class="attendance-verification-metrics">
        <?php foreach ($summary as $metric): ?>
            <li data-attendance-tone="<?= esc($metric['tone'], 'attr') ?>"><span><?= esc($metric['label']) ?></span><strong><?= esc($metric['value']) ?></strong></li>
        <?php endforeach ?>
    </ul>
    <p class="muted attendance-month-note">Totals cover all matching employees across pages. Working hours exclude recorded breaks.</p>
</section>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => $verificationFilters[$filters['status'] ?? ''] ?? ''], ['saveData' => false]) ?>
        <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter employee attendance verification']) ?>
            <label>Month <input type="text" data-date-picker="month" name="month" value="<?= esc($filters['month'], 'attr') ?>" required></label>
            <label>Branch
                <select name="branch">
                    <option value="">All available branches</option>
                    <?php foreach ($branches as $id => $branchOption): ?>
                        <option value="<?= (int) $id ?>"<?= (int) $id === ($filters['branch'] ?? null) ? ' selected' : '' ?>>
                            <?= esc($branchOption['name']) ?><?= $branchOption['archived_at'] === null ? '' : ' (archived)' ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Employee <input type="search" name="q" value="<?= esc($filters['q'], 'attr') ?>" maxlength="120" placeholder="Name or employee number"></label>
            <label>Verification status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($verificationFilters as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $key === ($filters['status'] ?? '') ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit">Apply filters</button>
                <?php if ($activeFilterCount > 0): ?>
                    <a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Reset</a>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?php $controls = ob_get_clean(); ?>
<?php ob_start(); ?>
    <nav class="page-tabs attendance-status-tabs attendance-verification-tabs" aria-label="Employee verification status">
        <?php foreach ($statusTabs as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>>
                <span><?= esc($tab['label']) ?></span><strong class="badge badge-neutral"><?= (int) $tab['count'] ?></strong>
            </a>
        <?php endforeach ?>
    </nav>
<?php $statusNavigation = ob_get_clean(); ?>
<div class="attendance-review-directory attendance-employee-verification-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => $controls, 'afterToolbar' => $statusNavigation,
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>

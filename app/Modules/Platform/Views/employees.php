<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Employees')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Find active employees across your companies and branches.<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<section class="card record-panel directory" aria-labelledby="employee-directory">
    <?php ob_start(); ?>
            <nav class="segmented" aria-label="Employee display">
                <?php foreach (['cards' => 'grid', 'list' => 'list'] as $mode => $icon): ?>
                    <a href="<?= esc(site_url('admin/employees') . '?' . http_build_query(['q' => $search, 'view' => $mode]), 'attr') ?>"
                       <?= $display === $mode ? 'aria-current="true"' : '' ?>><?= view('components/icon', ['icon' => $icon]) ?><?= esc(ucfirst($mode)) ?></a>
                <?php endforeach ?>
            </nav>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => (int) ($search !== ''), 'context' => ''], ['saveData' => false]) ?>
            <form method="get" action="<?= esc(site_url('admin/employees'), 'attr') ?>">
                <input type="hidden" name="view" value="<?= esc($display, 'attr') ?>">
                <label for="employee-search">Search employees
                    <input id="employee-search" name="q" type="search" maxlength="100" value="<?= esc($search, 'attr') ?>" placeholder="Name, company or branch">
                </label>
                <button type="submit"><?= esc(workspace_text('Search')) ?></button>
                <?php if ($search !== ''): ?><a class="button quiet" href="<?= esc(site_url('admin/employees') . '?' . http_build_query(['view' => $display]), 'attr') ?>">Clear</a><?php endif ?>
            </form>
        </details>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Active employees',
        'headingId' => 'employee-directory',
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php $rows = array_slice($employees, 0, 25); ?>
    <?php if ($rows === []): ?>
        <div class="empty-state">
            <?= view('components/icon', ['icon' => 'people']) ?>
            <p><?= $search === '' ? 'No active employees on this page.' : 'No employees match your search.' ?></p>
        </div>
    <?php elseif ($display === 'list'): ?>
        <div class="table-wrap" role="region" aria-label="Employee records" tabindex="0">
            <table><thead><tr><th scope="col"><?= esc(workspace_text('Employee')) ?></th><th scope="col"><?= esc(workspace_text('Company')) ?></th><th scope="col"><?= esc(workspace_text('Branch')) ?></th></tr></thead><tbody>
            <?php foreach ($rows as $employee): ?>
                <tr><th scope="row"><?= esc($employee['name']) ?></th><td><?= esc($employee['company']) ?></td><td><?= esc($employee['branch']) ?></td></tr>
            <?php endforeach ?>
            </tbody></table>
        </div>
    <?php else: ?>
        <ul class="record-grid">
            <?php foreach ($rows as $employee): ?>
                <li class="record-tile">
                    <span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($employee['name'], 0, 1))) ?></span>
                    <div><strong><?= esc($employee['name']) ?></strong><p><?= esc($employee['company']) ?></p><p><?= esc($employee['branch']) ?></p></div>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
    <?= view('components/pager', ['page' => $page, 'more' => count($employees) > 25, 'filters' => ['q' => $search, 'view' => $display]]) ?>
</section>
<?= $this->endSection() ?>

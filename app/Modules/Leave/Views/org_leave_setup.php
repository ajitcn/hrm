<nav class="page-tabs" aria-label="Leave setup">
    <?php foreach ($tabs as $tab): ?>
        <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
    <?php endforeach ?>
</nav>

<?php if ($recordView === 'types'): ?>
    <?= view('App\Modules\Leave\Views\org_leave_type_directory', compact('base', 'typeCollection', 'typeEditors', 'searchForm', 'filters', 'path'), ['saveData' => false]) ?>
<?php else: ?>
    <?= view('App\Modules\Leave\Views\org_leave_balance_directory', compact(
        'base', 'balanceCollection', 'ledgerCollection', 'employeeOptions', 'employeeId', 'year', 'canAdjust', 'balanceTypes',
        'activeFilterCount', 'resetUrl', 'path', 'key',
    ), ['saveData' => false]) ?>
<?php endif ?>

<?= view('components/record_status_tabs', ['tabs' => $tabs, 'label' => $label], ['saveData' => false]) ?>
<details class="payroll-page-picker">
    <summary>
        <?= view('components/icon', ['icon' => 'deduction'], ['saveData' => false]) ?>
        Payroll &amp; Salary
        <small>Switch page</small>
    </summary>
    <nav aria-label="<?= esc($label, 'attr') ?>">
        <?php foreach ($tabs as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>>
                <?= view('components/icon', ['icon' => $tab['icon']], ['saveData' => false]) ?>
                <?= esc($tab['label']) ?>
            </a>
        <?php endforeach ?>
    </nav>
</details>

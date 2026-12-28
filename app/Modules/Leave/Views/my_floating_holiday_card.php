<li class="my-floating-holiday-card" data-org-record>
    <header class="my-floating-holiday-heading">
        <span class="my-floating-holiday-icon"><?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?></span>
        <div>
            <strong><?= esc($row['name']) ?></strong>
            <?= view('components/record_cell', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?>
        </div>
    </header>
    <div class="my-floating-holiday-status">
        <?= view('components/record_cell', ['recordCell' => $row['cells'][1]], ['saveData' => false]) ?>
    </div>
    <?php if (! empty($row['actions'])): ?>
        <footer class="record-actions">
            <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
        </footer>
    <?php endif ?>
</li>

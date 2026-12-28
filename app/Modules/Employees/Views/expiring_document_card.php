<li data-org-record class="document-queue-card">
    <header class="lifecycle-card-heading">
        <div class="document-queue-card-title">
            <?= view('components/icon', ['icon' => 'file'], ['saveData' => false]) ?>
            <div>
                <strong><?= esc($row['name']) ?></strong>
                <small class="record-name-subtitle"><?= esc($row['subtitle']) ?></small>
            </div>
        </div>
        <?= view('components/record_cell', ['recordCell' => $row['cells'][3]], ['saveData' => false]) ?>
    </header>
    <dl>
        <div>
            <dt>Employee</dt>
            <dd><?= esc($row['cells'][0]) ?></dd>
        </div>
        <div>
            <dt><?= esc($row['dateLabel']) ?></dt>
            <dd><?= view('App\Modules\Employees\Views\expiring_document_date', ['recordCell' => $row['cells'][2]], ['saveData' => false]) ?></dd>
        </div>
        <div>
            <dt>Branch</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][1]], ['saveData' => false]) ?></dd>
        </div>
    </dl>
    <footer class="record-actions">
        <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
    </footer>
</li>

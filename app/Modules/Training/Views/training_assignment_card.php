<li class="training-assignment-card" data-org-record>
    <header class="lifecycle-card-heading">
        <div class="training-assignment-title">
            <strong><?= esc($row['name']) ?></strong>
            <small class="record-name-subtitle"><?= esc($row['subtitle']) ?></small>
        </div>
        <?= view('components/record_cell', ['recordCell' => $row['cells'][3]], ['saveData' => false]) ?>
    </header>
    <dl>
        <div>
            <dt>Employee</dt>
            <dd><?= view('App\Modules\Training\Views\training_employee_cell', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?></dd>
        </div>
        <div>
            <dt>Branch</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][1]], ['saveData' => false]) ?></dd>
        </div>
        <div>
            <dt>Due date</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][2]], ['saveData' => false]) ?></dd>
        </div>
        <?php if ($row['cells'][4] !== ''): ?>
            <div>
                <dt>Completed on</dt>
                <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][4]], ['saveData' => false]) ?></dd>
            </div>
        <?php endif ?>
        <?php if ($row['cells'][5] !== ''): ?>
            <div class="training-card-certificate">
                <dt>Certificate expiry</dt>
                <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][5]], ['saveData' => false]) ?></dd>
            </div>
        <?php endif ?>
    </dl>
    <footer class="record-actions">
        <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
    </footer>
</li>

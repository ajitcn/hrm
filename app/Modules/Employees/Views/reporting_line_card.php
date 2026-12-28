<li class="reporting-line-card" data-org-record>
    <header class="lifecycle-card-heading">
        <?= view('App\Modules\Employees\Views\reporting_line_identity', compact('row'), ['saveData' => false]) ?>
        <div class="record-actions">
            <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
        </div>
    </header>
    <div class="lifecycle-card-labels">
        <span class="badge employee-designation-badge"><?= esc($row['card']['designation']) ?></span>
        <span class="badge" title="Branch"><?= esc($row['card']['branch']) ?></span>
    </div>
    <dl class="reporting-line-facts">
        <div>
            <dt>Reports to</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['card']['reportsTo']], ['saveData' => false]) ?></dd>
        </div>
        <div>
            <dt>Direct reports</dt>
            <dd><?= (int) $row['card']['directReports'] ?></dd>
        </div>
    </dl>
</li>

<li class="my-request-card" data-org-record>
    <?= view('App\Modules\Approvals\Views\my_request_identity', ['row' => $row], ['saveData' => false]) ?>
    <div class="my-request-card-facts">
        <div class="my-request-submitted">
            <span>Submitted</span>
            <?= view('components/record_cell', ['recordCell' => $row['cells'][0]], ['saveData' => false]) ?>
        </div>
        <?= view('components/record_cell', ['recordCell' => $row['cells'][1]], ['saveData' => false]) ?>
    </div>
    <div class="record-actions">
        <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
    </div>
</li>

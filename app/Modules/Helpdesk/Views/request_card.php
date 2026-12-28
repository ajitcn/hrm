<li class="helpdesk-request-card" data-org-record>
    <div class="helpdesk-card-header">
        <?= view('App\Modules\Helpdesk\Views\request_identity', ['row' => $row], ['saveData' => false]) ?>
        <?= view('components/record_cell', ['recordCell' => $row['status']], ['saveData' => false]) ?>
    </div>
    <div class="helpdesk-card-requester">
        <?= view('components/icon', ['icon' => 'profile'], ['saveData' => false]) ?>
        <?= view('App\Modules\Helpdesk\Views\requester', ['recordCell' => $row['requester']], ['saveData' => false]) ?>
    </div>
    <div class="helpdesk-card-footer">
        <span class="badge badge-neutral"><?= esc($row['category']) ?></span>
        <span class="helpdesk-card-updated">Updated <?= esc($row['updated']) ?></span>
    </div>
</li>

<li class="announcement-card" data-org-record>
    <div class="announcement-card-heading">
        <?= view('App\Modules\Communications\Views\announcement_identity', ['row' => $row], ['saveData' => false]) ?>
        <?= view('components/record_cell', ['recordCell' => $row['statusBadge']], ['saveData' => false]) ?>
    </div>
    <dl class="announcement-card-facts">
        <div><dt>Audience</dt><dd><?= esc($row['audience']) ?></dd></div>
        <div><dt>Publish time</dt><dd><?= esc($row['time']) ?></dd></div>
    </dl>
    <?php if ($row['policy'] || $row['actions'] !== []): ?>
        <div class="announcement-card-footer">
            <?php if ($row['policy']): ?>
                <span><?= (int) $row['ackCount'] ?> <?= $row['ackCount'] === 1 ? 'acknowledgment' : 'acknowledgments' ?></span>
            <?php endif ?>
            <div class="record-actions">
                <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
            </div>
        </div>
    <?php endif ?>
</li>

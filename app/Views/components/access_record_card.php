<li class="access-record-card" data-org-record>
    <div class="access-record-header">
        <span class="access-record-icon"><?= view('components/icon', ['icon' => $row['card']['icon']], ['saveData' => false]) ?></span>
        <div class="access-record-account">
            <strong><?= esc($row['name']) ?></strong>
            <?= view('components/record_cell', ['recordCell' => $row['card']['status']], ['saveData' => false]) ?>
        </div>
    </div>
    <dl class="access-record-details">
        <?php if (isset($row['card']['organization'])): ?>
            <div>
                <dt><?= esc(workspace_text('Organization')) ?></dt>
                <dd><?= esc($row['card']['organization']) ?></dd>
            </div>
        <?php endif ?>
        <div>
            <dt><?= esc(workspace_text('Role')) ?></dt>
            <dd><span class="badge access-role-badge"><?= esc($row['card']['role']) ?></span></dd>
        </div>
        <div>
            <dt><?= esc(workspace_text('Scope')) ?></dt>
            <dd><?= esc($row['card']['scope']) ?></dd>
        </div>
        <?php if (! empty($row['card']['caseReview'])): ?>
            <div>
                <dt>Confidential case review</dt>
                <dd><?= view('components/record_cell', ['recordCell' => $row['card']['caseReview']], ['saveData' => false]) ?></dd>
            </div>
        <?php endif ?>
    </dl>
    <?php if ($row['actions'] !== []): ?>
        <div class="record-actions access-record-actions">
            <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
        </div>
    <?php endif ?>
</li>

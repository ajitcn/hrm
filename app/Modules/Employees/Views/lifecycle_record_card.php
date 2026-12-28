<li class="lifecycle-record-card" data-org-record>
    <header class="lifecycle-card-heading">
        <div class="lifecycle-card-identity">
            <strong><?= esc($row['name']) ?></strong>
            <?php if ($row['subtitle'] !== ''): ?>
                <small class="employee-number" title="Employee number"><?= esc($row['subtitle']) ?></small>
            <?php endif ?>
        </div>
        <?php if (! $row['card']['actionInFooter']): ?>
            <div class="record-actions">
                <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
            </div>
        <?php endif ?>
    </header>

    <div class="lifecycle-card-labels">
        <?= view('components/record_cell', ['recordCell' => $row['card']['status']], ['saveData' => false]) ?>
        <span class="badge" title="Branch"><?= esc($row['card']['branch']) ?></span>
    </div>

    <dl class="lifecycle-card-dates">
        <?php foreach ($row['card']['dates'] as $label => $value): ?>
            <div>
                <dt><?= esc(workspace_text($label)) ?></dt>
                <dd><?= view('components/record_cell', ['recordCell' => $value], ['saveData' => false]) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>

    <footer class="lifecycle-card-footer">
        <?php if (isset($row['card']['timingLabel'])): ?>
            <dl class="lifecycle-card-timing">
                <div>
                    <dt><?= esc(workspace_text($row['card']['timingLabel'])) ?></dt>
                    <dd><?= view('components/record_cell', [
                        'recordCell' => $row['card']['timing'],
                    ], ['saveData' => false]) ?></dd>
                </div>
            </dl>
        <?php endif ?>
        <?php if ($row['card']['actionInFooter']): ?>
            <div class="record-actions">
                <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
            </div>
        <?php endif ?>
    </footer>
</li>

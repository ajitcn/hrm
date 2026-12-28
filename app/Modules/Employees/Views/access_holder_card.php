<li data-org-record class="access-holder-card">
    <header class="lifecycle-card-heading">
        <?= view('App\Modules\Employees\Views\access_holder_identity', compact('row'), ['saveData' => false]) ?>
        <?php if ($row['actions'] !== [] && $row['forceActionMenu']): ?>
            <div class="record-actions">
                <?= view('components/record_actions', [
                    'actions' => $row['actions'], 'recordName' => $row['name'], 'forceActionMenu' => true,
                ], ['saveData' => false]) ?>
            </div>
        <?php endif ?>
    </header>
    <dl>
        <div class="access-holder-email">
            <dt>Account email</dt>
            <dd><?= esc($row['cells'][0]) ?></dd>
        </div>
        <div>
            <dt>Role</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][1]], ['saveData' => false]) ?></dd>
        </div>
        <div>
            <dt>Grant scope</dt>
            <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][2]], ['saveData' => false]) ?></dd>
        </div>
        <?php if (isset($row['cells'][3])): ?>
            <div class="access-holder-revocation">
                <dt>Revoked on</dt>
                <dd><?= view('components/record_cell', ['recordCell' => $row['cells'][3]], ['saveData' => false]) ?></dd>
            </div>
        <?php endif ?>
    </dl>
    <?php if ($row['actions'] !== [] && ! $row['forceActionMenu']): ?>
        <footer class="record-actions">
            <?= view('components/record_actions', ['actions' => $row['actions'], 'recordName' => $row['name']], ['saveData' => false]) ?>
        </footer>
    <?php endif ?>
</li>

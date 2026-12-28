<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Input details',
        'controls' => view('components/record_cell', ['recordCell' => [
            'badge' => $entry['state'], 'tone' => $entry['approved'] ? 'success' : 'neutral',
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <dl class="attendance-dashboard-facts">
        <?php foreach ($entry['fields'] as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <?php if ($entry['locked']): ?><p class="muted">This month has a final payroll lock or a filed payslip.</p><?php endif ?>
    <?php if (! $entry['currencyMatches']): ?><p class="muted">The recorded currency differs from the organization’s current payroll currency.</p><?php endif ?>
</section>

<?php if (isset($entry['arrears'])): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Salary arrears workpaper']], ['saveData' => false]) ?>
        <p>Salary approval <?= esc($entry['arrears']['reason']) ?> · <?= (int) $entry['arrears']['units'] ?> of <?= (int) $entry['arrears']['denominator'] ?> payable half-days</p>
        <div class="table-wrap" role="region" aria-label="Salary arrears calculation" tabindex="0">
            <table>
                <thead><tr><th scope="col"><?= esc(workspace_text('Component')) ?></th><th scope="col">Locked monthly</th><th scope="col">Corrected monthly</th>
                    <th scope="col">Locked earnings</th><th scope="col">Corrected earnings</th></tr></thead>
                <tbody><?php foreach ($entry['arrears']['rows'] as $row): ?>
                    <tr><?php foreach ($row as $cell): ?><td><?= esc($cell) ?></td><?php endforeach ?></tr>
                <?php endforeach ?></tbody>
            </table>
        </div>
    </section>
<?php endif ?>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Input history']], ['saveData' => false]) ?>
    <ul class="history">
        <?php foreach ($entry['history'] as $event): ?>
            <li>
                <strong><?= esc($event['title']) ?></strong>
                <span><?= esc($event['actor'] . ' · ' . $event['date']) ?></span>
                <span><?= esc($event['type'] . ' · ' . $event['month'] . ' · ' . $event['amount']) ?></span>
                <span><?= esc($event['reason']) ?></span>
                <?php if ($event['note'] !== null): ?><span><?= esc($event['note']) ?></span><?php endif ?>
            </li>
        <?php endforeach ?>
    </ul>
</section>

<?php foreach ($entry['actions'] as $action): ?>
    <section class="card org-editor" id="input-<?= esc($action['key'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($action['label']) ?></h2>
        <?= form_open($entry['url'], ['class' => 'stack', 'autocomplete' => 'off'], ['action' => $action['key'], 'revision' => $entry['revision']]) ?>
            <p><?= esc($entry['title'] . ' · ' . $entry['employee']) ?></p>
            <?php if ($action['key'] === 'edit'): ?>
                <?= view('App\Modules\Payroll\Views\payroll_input_fields', ['fields' => $entry['form']], ['saveData' => false]) ?>
            <?php else: ?>
                <p><strong><?= esc($entry['reviewTerms']) ?></strong></p>
                <?php if (in_array($action['key'], ['approve', 'return'], true)): ?>
                    <p><?= esc($entry['fields']['Reason']) ?></p>
                    <?php if (isset($entry['planSource'])): ?>
                        <p>Authorization reference <?= esc($entry['fields']['Authorization reference']) ?></p>
                    <?php endif ?>
                <?php endif ?>
                <?php if ($action['key'] !== 'submit'): ?>
                    <label>Action reason<textarea name="action_reason" rows="3" maxlength="250" required></textarea></label>
                <?php endif ?>
            <?php endif ?>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= $action['key'] === 'edit' ? 'Save draft' : esc($action['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

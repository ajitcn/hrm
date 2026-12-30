<div class="input-review">
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Input details', 'icon' => 'file', 'meta' => 'Revision ' . $entry['revision'],
        'controls' => view('components/record_cell', ['recordCell' => [
            'badge' => $entry['state'], 'tone' => $entry['tone'],
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <div class="input-review-body">
        <div class="input-review-total" data-direction="<?= esc($entry['direction'], 'attr') ?>">
            <span><?= esc($entry['amountLabel']) ?></span>
            <strong><?= esc($entry['fields']['Amount']) ?></strong>
            <p><?= esc($entry['summary']) ?></p>
        </div>
        <dl class="input-review-facts">
            <?php foreach ($entry['facts'] as $label => $value): ?>
                <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
            <?php endforeach ?>
        </dl>
    </div>
    <div class="input-review-notes">
        <div><strong>Input reason</strong><p><?= esc($entry['fields']['Reason']) ?></p></div>
        <?php if ($entry['latestNote']): ?>
            <div><strong>Latest action note</strong><p><?= esc($entry['latestNote']) ?></p></div>
        <?php endif ?>
    </div>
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
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Input history', 'icon' => 'clock', 'meta' => $entry['historyLabel'],
    ]], ['saveData' => false]) ?>
    <?php if (! $entry['history']): ?><p class="muted">No revisions recorded.</p><?php endif ?>
    <ol class="input-review-log">
        <?php foreach ($entry['history'] as $event): ?>
            <li>
                <details>
                    <summary>
                        <?= view('components/record_cell', ['recordCell' => [
                            'badge' => $event['title'], 'tone' => $event['tone'],
                        ]], ['saveData' => false]) ?>
                        <span><?= esc($event['actor']) ?> · <?= esc($event['date']) ?></span>
                        <strong><?= esc($event['amount']) ?></strong>
                    </summary>
                    <div class="input-review-notes">
                        <div><strong><?= esc($event['type']) ?> · <?= esc($event['month']) ?></strong><p><?= esc($event['reason']) ?></p></div>
                        <?php if ($event['note'] !== null): ?>
                            <div><strong>Action note</strong><p><?= esc($event['note']) ?></p></div>
                        <?php endif ?>
                    </div>
                </details>
            </li>
        <?php endforeach ?>
    </ol>
</section>
</div>

<?php foreach ($entry['actions'] as $action): ?>
    <section class="card org-editor" id="input-<?= esc($action['key'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($action['label']) ?></h2>
        <?= form_open($entry['url'], ['class' => 'stack', 'autocomplete' => 'off'], ['action' => $action['key'], 'revision' => $entry['revision']]) ?>
            <p><?= esc($entry['title'] . ' · ' . $entry['employee']) ?></p>
            <?php if ($action['key'] === 'edit'): ?>
                <?= view('App\Modules\Payroll\Views\payroll_input_fields', ['fields' => $entry['form']], ['saveData' => false]) ?>
            <?php else: ?>
                <p class="training-editor-context"><strong><?= esc($entry['reviewTerms']) ?></strong></p>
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

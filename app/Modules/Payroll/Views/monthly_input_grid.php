<section class="card record-panel" data-month-sheet>
    <div class="pay-review-bar">
        <a href="<?= esc($grid['back'], 'attr') ?>">← One-time inputs</a>
        <?= form_open($grid['path'], ['method' => 'get', 'aria-label' => 'Find worksheet employees'], ['month' => $grid['month'], 'sheet' => '1']) ?>
            <input type="search" name="find" maxlength="120" aria-label="Name or employee number" placeholder="Name or employee number" value="<?= esc($grid['filters']['find'], 'attr') ?>">
            <?php foreach ($grid['choices'] as $key => $choice): ?>
                <select name="<?= esc($key, 'attr') ?>" aria-label="<?= esc($choice['label'], 'attr') ?>">
                    <option value=""><?= esc($choice['label']) ?> · All</option>
                    <?php foreach ($choice['names'] as $name): ?>
                        <option<?= $grid['filters'][$key] === $name ? ' selected' : '' ?> value="<?= esc($name, 'attr') ?>"><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
            <?php endforeach ?>
            <button type="submit" class="quiet">Filter</button>
        <?= form_close() ?>
    </div>
    <p>Active, numbered employees only. Enter new one-time amounts and a reason. Review this page before filtering or changing pages. Permanent salary stays unchanged.</p>
    <?php if ($grid['rows']): ?>
        <?= form_open($grid['post'], ['class' => 'stack', 'data-adjustment-grid' => ''], ['month' => $grid['month'], 'operation' => 'manual']) ?>
            <div class="table-wrap" data-record-table tabindex="0">
                <table>
                    <thead><tr><th>Employee</th><th>Incentive</th><th>Bonus</th><th>Authorized deduction</th><th>Reason</th><th>Input difference</th></tr></thead>
                    <tbody>
                    <?php foreach ($grid['rows'] as $i => $person): ?>
                        <tr><th scope="row"><?= esc($person['name']) ?><small><?= esc($person['number']) ?> · <?= esc($person['branch_name']) ?></small>
                            <input type="hidden" name="entries[<?= (int) $i ?>][]" value="<?= esc($person['number'], 'attr') ?>"></th>
                            <?php foreach (['Incentive', 'Bonus', 'Deduction'] as $type): ?>
                                <td data-caption="<?= esc($type, 'attr') ?>"><input aria-label="<?= esc($type . ' · ' . $person['name'], 'attr') ?>" name="entries[<?= (int) $i ?>][]" inputmode="decimal" pattern="[0-9]{1,8}([.][0-9]{1,2})?" placeholder="0.00"></td>
                            <?php endforeach ?>
                            <td data-caption="Reason"><input aria-label="Reason · <?= esc($person['name'], 'attr') ?>" name="entries[<?= (int) $i ?>][]" maxlength="250"></td>
                            <td data-caption="Input difference"><output>—</output></td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <small>Input difference shows entered earnings less deductions before tax. Review take-home pay in the final payroll register.</small>
            <div class="workspace-actions"><button type="submit">Review changes</button></div>
        <?= form_close() ?>
    <?php else: ?><p>No eligible employees match this selection.</p><?php endif ?>
    <?= view('components/pager', $grid['pager'], ['saveData' => false]) ?>
</section>

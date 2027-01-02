<details class="card month-import" id="batch-preview"<?= $preview ? ' open' : '' ?>>
    <summary>Import monthly adjustments · <?= esc($label) ?></summary>
    <?php if (! $preview): ?>
        <p>Use one row per employee number. Enter positive amounts for incentives, bonuses and authorized deductions. Leave unused amounts blank. Record overtime and loan recoveries through their approved source.</p>
        <p>The file covers all authorized branches, regardless of list filters. Review the month and employees before saving.</p>
        <?= form_open_multipart($path, ['class' => 'stack'], ['operation' => 'preview', 'month' => $month]) ?>
            <label>Excel workbook · 250 rows maximum, 1 MB<input type="file" name="sheet" required accept=".xlsx"></label>
            <div class="workspace-actions">
                <a href="<?= esc($template, 'attr') ?>" download>Download template</a>
                <button type="submit">Preview adjustments</button>
            </div>
        <?= form_close() ?>
    <?php else: ?>
        <p>Preview only · <?= esc($label) ?> · Valid for 15 minutes after preview. No inputs have been saved.</p>
        <?php if ($preview['errors']): ?>
            <p role="alert">Discard this preview and correct the entries before saving. <a href="<?= esc($errors, 'attr') ?>" download>Download error report</a></p>
            <?php foreach ($preview['errors'] as [$line, $problem]): ?><p>Row <?= (int) $line ?> · <?= esc($problem) ?></p><?php endforeach ?>
        <?php else: ?>
            <div class="table-wrap" tabindex="0">
                <table>
                    <thead><tr><th>Row</th><th>Employee</th><th>Branch</th><th>Type</th><th>Amount</th><th>Reason</th></tr></thead>
                    <tbody>
                    <?php foreach ($preview['items'] as $item): ?>
                        <tr><td><?= (int) $item['line'] ?></td><td><?= esc($item['employee']) ?></td><td><?= esc($item['branch']) ?></td>
                            <td><?= esc($item['label']) ?></td><td><?= esc($item['amount']) ?></td><td><?= esc($item['input_reason']) ?></td></tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php foreach ($preview['totals'] as $category => $total): ?>
                <strong><?= esc($category) ?> · <?= esc($total) ?></strong>
            <?php endforeach ?>
        <?php endif ?>
        <?= form_open($path, ['class' => 'workspace-actions'], ['month' => $month, 'preview' => $preview['token']]) ?>
            <button class="quiet" type="submit" name="operation" value="cancel">Discard preview</button>
            <?php if (! $preview['errors']): ?>
                <button type="submit" name="operation" value="apply">Save <?= count($preview['items']) ?> drafts</button>
            <?php endif ?>
        <?= form_close() ?>
    <?php endif ?>
</details>

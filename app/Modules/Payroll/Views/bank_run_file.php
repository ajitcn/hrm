<section class="card record-panel">
    <h2>Bank file status</h2>
    <?php if ($file !== null): ?>
        <p><span class="badge status-active">Generated</span> <?= esc($file['filename']) ?></p>
        <?php if ($canExport): ?><a class="button" href="<?= esc(site_url($path . '/download'), 'attr') ?>" download><?= esc(workspace_text('Download bank file')) ?></a><?php endif ?>
    <?php elseif ($canGenerate): ?>
        <p class="muted">Choose an approved layout to generate the bank file.</p>
    <?php else: ?>
        <p>Generation requires an approved layout and a payment outstanding.</p>
    <?php endif ?>
</section>
<?php if ($history !== []): ?>
    <section class="card record-panel">
        <h2>File history</h2>
        <ul class="history">
            <?php foreach ($history as $version): ?>
                <li><strong><?= esc($version['filename']) ?> · Version <?= (int) $version['revision'] ?></strong>
                    <span><?= esc($version['voided_at'] === null ? 'Active' : 'Voided · ' . $version['void_reason']) ?></span>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>
<?php if ($canVoid): ?>
    <section class="card org-editor" id="void-bank-file" data-record-editor tabindex="-1">
        <h2>Void bank file</h2>
        <?= form_open($path, ['class' => 'stack'], ['action' => 'void', 'file_id' => (string) $file['id']]) ?>
            <label>Bank rejection reference or reason the file was never used<textarea name="reason" rows="3" maxlength="200" required></textarea></label>
            <button type="submit">Void file</button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canGenerate): ?>
    <section class="card org-editor" id="generate-bank-file" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Generate bank file')) ?></h2>
        <?= form_open($path, ['class' => 'stack', 'autocomplete' => 'off'], ['key' => $requestKey]) ?>
            <label><?= esc(workspace_text('Approved bank layout')) ?><select name="layout_id" required>
                <option value=""><?= esc(workspace_text('Choose a layout')) ?></option>
                <?php foreach ($options as $option): ?><option value="<?= (int) $option['id'] ?>"><?= esc($option['name'] . ' #' . $option['id']) ?></option><?php endforeach ?>
            </select></label>
            <label>Requested payment date<input type="text" data-date-picker="date" name="payment_date" required></label>
            <label>Debit account when required by the layout<input name="debit_account" maxlength="40"></label>
            <button type="submit"><?= esc(workspace_text('Generate file')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>

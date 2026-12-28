<section class="card org-records record-panel">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc(site_url($action), 'attr') ?>"><?= esc(workspace_text('Employee directory')) ?></a>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Import employee drafts',
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <p class="muted">Import up to 250 drafts from CSV or Excel. Put the headings below in the first row of the first worksheet. Use DD-MM-YYYY or an Excel date for start dates. Review drafts before inviting employees.</p>
    <p><code><?= esc($headers) ?></code></p>
    <ul class="history">
        <?php foreach ($branches as $branch): ?><li><?= esc($branch['name']) ?> · ID <?= (int) $branch['id'] ?></li><?php endforeach ?>
    </ul>
</section>
<section class="card org-editor" id="employee-import" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Import employees')) ?></h2>
    <?= form_open_multipart($action . '/import', ['class' => 'stack']) ?>
        <label><?= esc(workspace_text('Employee file')) ?><input type="file" name="employees_csv" accept=".csv,.xlsx" required></label>
        <button type="submit"><?= esc(workspace_text('Import drafts')) ?></button>
    <?= form_close() ?>
</section>

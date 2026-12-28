<section class="card org-editor" id="photo-form" data-record-editor tabindex="-1">
    <h2><?= esc($title) ?></h2>
    <?= form_open_multipart($url, ['class' => 'stack']) ?>
        <label>JPEG or PNG up to 1 MB<input type="file" name="photo" accept="image/jpeg,image/png" required></label>
        <button type="submit"><?= esc(workspace_text('Save photo')) ?></button>
    <?= form_close() ?>
</section>

<div class="field-pair">
    <label><?= esc(workspace_text('Category')) ?><select name="category_id">
        <option value="">Uncategorized</option>
        <?php foreach ($categories as $id => $name): ?>
            <option value="<?= (int) $id ?>"<?= (int) $categoryId === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
        <?php endforeach ?>
    </select></label>
    <label>Expiry date<input type="text" data-date-picker="date" name="expires_on" value="<?= esc($expiresOn ?? '', 'attr') ?>"></label>
</div>

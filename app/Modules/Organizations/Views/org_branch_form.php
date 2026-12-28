<?= form_open($action, ['class' => 'stack'], $hiddenFields ?? []) ?>
    <div class="field-pair">
        <label><?= esc(workspace_text('Branch name')) ?>
            <input name="name" value="<?= esc($branch['name'] ?? '', 'attr') ?>" maxlength="120" required>
        </label>
        <label><?= esc(workspace_text('Time zone')) ?>
            <input name="timezone" value="<?= esc($branch['timezone'] ?? $org['timezone'], 'attr') ?>" required>
        </label>
    </div>
    <label>Branch address (optional)
        <textarea name="address" rows="3" maxlength="<?= \App\Modules\Organizations\Services\BranchLocationDetails::ADDRESS_LIMIT ?>"
            placeholder="Street, city, state, postcode and country"><?= esc($branch['address'] ?? '') ?></textarea>
    </label>
    <label>Google Maps link (optional)
        <input type="url" name="google_maps_url" value="<?= esc($branch['google_maps_url'] ?? '', 'attr') ?>"
            maxlength="<?= \App\Modules\Organizations\Services\BranchLocationDetails::URL_LIMIT ?>"
            placeholder="https://maps.app.goo.gl/…">
        <small class="muted field-help">Paste the link from Google Maps → Share. Use it later to set the attendance pin.</small>
    </label>
    <div class="workspace-actions"><button type="submit"><?= esc(workspace_text($submitLabel)) ?></button></div>
<?= form_close() ?>

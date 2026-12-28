<div class="field-pair">
    <label><?= esc(workspace_text('Start date')) ?><input type="text" data-date-picker="date" name="starts_on" value="<?= esc($row['starts_on'] ?? '', 'attr') ?>"></label>
    <label><?= esc(workspace_text('End date')) ?><input type="text" data-date-picker="date" name="ends_on" value="<?= esc($row['ends_on'] ?? '', 'attr') ?>"></label>
</div>
<p class="muted field-help">Use both dates for a temporary location. The end date is included in <?= esc($row['timezone']) ?>. Leave both blank for an ongoing location.</p>

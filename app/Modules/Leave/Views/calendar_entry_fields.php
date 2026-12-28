<div class="field-pair">
    <label><?= esc(workspace_text('Name')) ?><input name="name" maxlength="100" value="<?= esc($entry['name'] ?? '', 'attr') ?>" required></label>
    <label><?= esc(workspace_text('Date')) ?>
        <input name="work_date" type="text" data-date-picker="date" data-min="<?= (int) $year ?>-01-01" data-max="<?= (int) $year ?>-12-31"
            value="<?= esc($entry['date'], 'attr') ?>"<?= $newEntry ? ' data-record-editor-date' : '' ?> required>
    </label>
</div>
<label><?= esc(workspace_text('Scope')) ?>
    <select name="branch">
        <?php if ($canUseCompanyScope): ?>
            <option value=""<?= $entry['branchId'] === 0 ? ' selected' : '' ?>>Company-wide</option>
        <?php endif ?>
        <?php foreach ($branchNames as $id => $name): ?>
            <option value="<?= (int) $id ?>"<?= $entry['branchId'] === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
        <?php endforeach ?>
        <?php if ($entry['branchId'] !== 0 && ! isset($branchNames[$entry['branchId']])): ?>
            <option value="<?= (int) $entry['branchId'] ?>" selected>Archived branch</option>
        <?php endif ?>
    </select>
</label>
<label class="calendar-event-details">Event details (optional)
    <textarea name="description" rows="3" maxlength="500"><?= esc($entry['description'] ?? '') ?></textarea>
</label>

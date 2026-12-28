<div class="record-search-controls">
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $recordSearch['activeCount'], 'context' => ''], ['saveData' => false]) ?>
        <?= form_open($recordSearch['path'], ['method' => 'get', 'data-record-search' => '', 'aria-label' => workspace_text($recordSearch['label'] ?? 'Filters')], $recordSearch['hidden'] ?? []) ?>
            <?php if (isset($recordSearch['label'])): ?>
                <label><?= esc(workspace_text($recordSearch['label'])) ?>
                    <input type="search" name="q" maxlength="120" value="<?= esc($recordSearch['q'], 'attr') ?>"
                        <?= isset($recordSearch['placeholder']) ? 'placeholder="' . esc($recordSearch['placeholder'], 'attr') . '"' : '' ?>>
                </label>
            <?php endif ?>
            <?php foreach ($recordSearch['textFilters'] ?? [] as $name => $field): ?>
                <label><?= esc(workspace_text($field['label'])) ?>
                    <input type="search" name="<?= esc($name, 'attr') ?>" maxlength="<?= (int) $field['maxLength'] ?>"
                        value="<?= esc($field['value'], 'attr') ?>">
                </label>
            <?php endforeach ?>
            <?php if (! empty($recordSearch['statuses'])): ?>
                <label><?= esc(lang('Workspace.status')) ?>
                    <select name="status">
                        <option value=""><?= esc(lang('Workspace.allStatuses')) ?></option>
                        <?php foreach ($recordSearch['statuses'] as $status): ?>
                            <option value="<?= esc($status, 'attr') ?>"<?= $status === $recordSearch['status'] ? ' selected' : '' ?>><?= esc($recordSearch['statusLabels'][$status] ?? workspace_text($status)) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <?php foreach ($recordSearch['selects'] ?? [] as $name => $select): ?>
                <label><?= esc($select['label']) ?>
                    <select name="<?= esc($name, 'attr') ?>">
                        <option value=""><?= esc($select['placeholder']) ?></option>
                        <?php foreach ($select['options'] as $id => $label): ?>
                            <option value="<?= esc((string) $id, 'attr') ?>"<?= $select['value'] === (string) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endforeach ?>
            <?php foreach ($recordSearch['dates'] ?? [] as $name => $date): ?>
                <label><?= esc($date['label']) ?>
                    <input name="<?= esc($name, 'attr') ?>" type="text" data-date-picker="date" value="<?= esc($date['value'], 'attr') ?>"
                        <?= isset($date['min']) ? 'data-min="' . esc($date['min'], 'attr') . '"' : '' ?>
                        <?= isset($date['max']) ? 'data-max="' . esc($date['max'], 'attr') . '"' : '' ?>>
                </label>
            <?php endforeach ?>
            <div class="workspace-actions"><button type="submit"><?= esc(lang('Workspace.applyFilters')) ?></button></div>
        <?= form_close() ?>
    </details>
    <?php if ($recordSearch['activeCount'] > 0): ?>
        <a class="button quiet record-search-reset" href="<?= esc($recordSearch['resetUrl'], 'attr') ?>"
            aria-label="Clear filters"><?= esc(lang('Workspace.reset')) ?></a>
    <?php endif ?>
</div>

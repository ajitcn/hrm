<?php ob_start(); ?>
    <?= view('components/record_view_controls', [], ['saveData' => false]) ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => 0, 'context' => ''], ['saveData' => false]) ?>
        <div class="org-record-filter">
            <label class="org-filter-label">
                <span><?= esc($filter['label']) ?></span>
                <span class="org-search-input"><?= view('components/icon', ['icon' => 'search'], ['saveData' => false]) ?><input type="search" placeholder="<?= esc($filter['placeholder'], 'attr') ?>" autocomplete="off"></span>
            </label>
            <?php if (! empty($filter['statuses'])): ?>
                <label><?= esc(lang('Workspace.status')) ?>
                    <select data-org-status>
                        <option value=""><?= esc(lang('Workspace.allStatuses')) ?></option>
                        <?php foreach ($filter['statuses'] as $status): ?>
                            <option value="<?= esc($status, 'attr') ?>"><?= esc($status) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <button type="button" class="quiet" data-org-reset-filters hidden><?= esc(lang('Workspace.clear')) ?></button>
        </div>
    </details>
<?= view('components/record_toolbar', ['toolbar' => [
    'heading' => $filter['heading'], 'clientCount' => true, 'meta' => $filter['meta'] ?? '', 'controls' => ob_get_clean(),
]], ['saveData' => false]) ?>

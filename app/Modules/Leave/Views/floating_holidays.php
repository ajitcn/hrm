<?php if ($range['error'] !== null): ?>
    <p class="feedback error" role="alert"><?= esc($range['error']) ?></p>
<?php endif ?>
<?php if ($selectedByYear !== []): ?>
    <ul class="floating-year-summary" aria-label="Holiday selections by year">
        <?php foreach ($selectedByYear as $selectionYear => $selected): ?>
            <li><strong><?= (int) $selectionYear ?></strong><span class="badge"><?= (int) $selected ?> selected</span></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => $yearLabel], ['saveData' => false]) ?>
        <form method="get" action="<?= esc(site_url($path), 'attr') ?>">
            <div class="field-pair">
                <label>From year<input type="number" min="1000" max="9999" step="1" name="from_year" value="<?= esc((string) ($yearInputs['from'] ?? ''), 'attr') ?>" placeholder="YYYY"></label>
                <label>To year<input type="number" min="1000" max="9999" step="1" name="to_year" value="<?= esc((string) ($yearInputs['to'] ?? ''), 'attr') ?>" placeholder="YYYY"></label>
            </div>
            <label>Holiday name<input type="search" name="q" maxlength="120" value="<?= esc($q, 'attr') ?>"></label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?>
                    <a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Clear filters</a>
                <?php endif ?>
            </div>
        </form>
    </details>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor" id="floating-new" data-record-editor tabindex="-1">
        <h2>Publish floating holiday</h2>
        <?= form_open($path, ['class' => 'stack'], $filterFields) ?>
            <label>Holiday name<input name="name" minlength="3" maxlength="120" required></label>
            <label><?= esc(workspace_text('Date')) ?><input name="work_date" type="text" data-date-picker="date" required></label>
            <label>Available to<select name="branch">
                <?php if ($canUseCompanyScope): ?><option value=""><?= esc(workspace_text('Entire organization')) ?></option><?php endif ?>
                <?php foreach ($branches as $branch): ?><option value="<?= (int) $branch['id'] ?>"><?= esc($branch['name']) ?></option><?php endforeach ?>
            </select></label>
            <div><button type="submit">Publish option</button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="floating-option-<?= $editor['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <p class="floating-editor-context"><?= esc($editor['name']) ?> · <time datetime="<?= esc($editor['date'], 'attr') ?>"><?= esc(display_date($editor['date'])) ?></time></p>
        <?= form_open($path . '/' . $editor['target'] . '/' . $editor['method'], ['class' => 'stack'], $filterFields) ?>
            <?php if ($editor['method'] === 'archive'): ?>
                <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="120" required></textarea></label>
            <?php elseif ($editor['method'] === 'choose'): ?>
                <p>This uses one choice from your <?= esc(substr($editor['date'], 0, 4)) ?> floating holiday allowance.</p>
            <?php elseif ($editor['method'] === 'withdraw'): ?>
                <p>This removes your selection and returns one choice to your <?= esc(substr($editor['date'], 0, 4)) ?> allowance.</p>
            <?php endif ?>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"<?= $editor['method'] === 'withdraw' ? ' data-action-tone="danger"' : '' ?>><?= esc($editor['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

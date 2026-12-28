<?php if ($queue === null): ?>
    <p class="card empty-state"><?= esc($message) ?></p>
<?php else: ?>
    <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $queue['activeCount'], 'context' => ''], ['saveData' => false]) ?>
            <?= form_open($queue['path'], ['method' => 'get', 'aria-label' => 'Filter statutory policy versions']) ?>
                <label><?= esc(workspace_text('Scheme')) ?>
                    <select name="scheme">
                        <option value="">All schemes</option>
                        <?php foreach ($queue['schemes'] as $key => $label): ?>
                            <option value="<?= esc($key, 'attr') ?>"<?= $queue['filters']['scheme'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label><?= esc(workspace_text('Status')) ?>
                    <select name="state">
                        <option value=""><?= esc(workspace_text('All statuses')) ?></option>
                        <?php foreach ($queue['states'] as $key => $label): ?>
                            <option value="<?= esc($key, 'attr') ?>"<?= $queue['filters']['state'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                    <?php if ($queue['activeCount'] > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url($queue['path']), 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $queue['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
    <?= view('components/pager', $queue['pager'], ['saveData' => false]) ?>
    <?php if ($queue['form'] !== null): ?>
        <?= view('App\Modules\Payroll\Views\statutory_policy_form', ['path' => $queue['path'], 'form' => $queue['form']], ['saveData' => false]) ?>
    <?php endif ?>
<?php endif ?>

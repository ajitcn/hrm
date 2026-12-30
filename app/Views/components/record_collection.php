<?php
$responsiveRows = ! empty($collection['responsiveRows']);
// List and Cards share the same escaped default cells within this render only.
$defaultCells = [];
ob_start();
?>
    <?= $collection['navigation'] ?? '' ?>
    <?php if ($collection['rows'] !== []): ?>
        <?= view('components/record_view_controls', [], ['saveData' => false]) ?>
    <?php endif ?>
    <?= $collection['filters'] ?? '' ?>
<?php $recordControls = ob_get_clean(); ?>
<section class="card record-panel org-records record-directory" data-org-record-list="<?= esc($collection['key'], 'attr') ?>"<?= $responsiveRows ? ' data-responsive-rows' : '' ?>>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $collection['heading'], 'meta' => $collection['meta'] ?? null, 'controls' => $recordControls,
    ]], ['saveData' => false]) ?>
    <?= $collection['afterToolbar'] ?? '' ?>
    <?php if ($collection['rows'] === []): ?>
        <p class="empty-state"><?= esc(workspace_text($collection['empty'])) ?></p>
    <?php else: ?>
        <?= $collection['selection'] ?? '' ?>
        <div class="table-wrap" data-record-table role="region" aria-label="<?= esc($collection['heading'], 'attr') ?>" tabindex="0">
            <table<?= $responsiveRows ? ' role="table"' : '' ?>>
                <thead<?= $responsiveRows ? ' role="rowgroup"' : '' ?>>
                    <tr<?= $responsiveRows ? ' role="row"' : '' ?>>
                        <th scope="col"<?= $responsiveRows ? ' role="columnheader"' : '' ?>><?= esc(workspace_text($collection['nameColumn'] ?? 'Name')) ?></th>
                        <?php foreach ($collection['columns'] as $column): ?><th scope="col"<?= $responsiveRows ? ' role="columnheader"' : '' ?>><?= esc(workspace_text($column)) ?></th><?php endforeach ?>
                        <?php if (empty($collection['readOnly'])): ?><th class="record-action-column" scope="col"<?= $responsiveRows ? ' role="columnheader"' : '' ?>>Actions</th><?php endif ?>
                    </tr>
                </thead>
                <tbody<?= $responsiveRows ? ' role="rowgroup"' : '' ?>>
                    <?php foreach ($collection['rows'] as $rowKey => $row): ?>
                        <tr<?= $responsiveRows ? ' role="row"' : '' ?>>
                            <th scope="row"<?= $responsiveRows ? ' role="rowheader"' : '' ?>><?php if (isset($collection['identityView'])): ?>
                                    <?= view($collection['identityView'], ['row' => $row], ['saveData' => false]) ?>
                                <?php elseif (isset($collection['identityIcon'])): ?>
                                    <span class="record-row-identity">
                                        <?= view('components/icon', ['icon' => $collection['identityIcon']], ['saveData' => false]) ?>
                                        <span><?= esc($row['name']) ?></span>
                                    </span>
                                <?php elseif (isset($row['nameHref'])): ?>
                                    <a href="<?= esc($row['nameHref'], 'attr') ?>"><?= esc($row['name']) ?></a>
                                <?php else: ?><?= esc($row['name']) ?><?php endif ?>
                                <?php if (! isset($collection['identityView'])): ?>
                                    <?php if (isset($collection['subtitleView'])): ?>
                                        <?= view($collection['subtitleView'], ['row' => $row], ['saveData' => false]) ?>
                                    <?php elseif (! empty($row['subtitle'])): ?>
                                        <small class="record-name-subtitle"><?= esc($row['subtitle']) ?></small>
                                    <?php endif ?>
                                <?php endif ?>
                            </th>
                            <?php foreach ($row['cells'] as $index => $cell): ?>
                                <?php
                                $cellHtml = view($collection['cellViews'][$index] ?? 'components/record_cell', ['recordCell' => $cell], ['saveData' => false]);
                                if (! isset($collection['cardView']) && ! isset($collection['cellViews'][$index])) {
                                    $defaultCells[$rowKey][$index] = $cellHtml;
                                }
                                ?>
                                <td<?= $responsiveRows ? ' role="cell" data-column="' . esc(workspace_text($collection['columns'][$index]), 'attr') . '"' : '' ?>><?= $cellHtml ?></td>
                            <?php endforeach ?>
                            <?php if (empty($collection['readOnly'])): ?>
                                <td class="record-action-column<?= empty($row['actions']) ? ' record-action-empty' : '' ?>"<?= $responsiveRows ? ' role="cell"' : '' ?>>
                                    <div class="record-actions">
                                        <?php if (empty($row['actions'])): ?>
                                            <span class="muted" aria-label="No available action">—</span>
                                        <?php else: ?>
                                            <?= view('components/record_actions', [
                                                'actions' => $row['actions'] ?? [], 'recordName' => $row['name'],
                                                'forceActionMenu' => $collection['forceActionMenu'] ?? false,
                                            ], ['saveData' => false]) ?>
                                        <?php endif ?>
                                    </div>
                                </td>
                            <?php endif ?>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <ul class="org-record-items record-directory-cards" data-record-cards hidden>
            <?php foreach ($collection['rows'] as $rowKey => $row): ?>
                <?php if (isset($collection['cardView'])): ?>
                    <?= view($collection['cardView'], ['row' => $row], ['saveData' => false]) ?>
                    <?php continue ?>
                <?php endif ?>
                <li data-org-record>
                    <?php if (empty($row['subtitle'])): ?>
                        <strong><?= esc($row['name']) ?></strong>
                    <?php else: ?>
                        <div>
                            <?php if (isset($row['nameHref'])): ?>
                                <strong><a href="<?= esc($row['nameHref'], 'attr') ?>"><?= esc($row['name']) ?></a></strong>
                            <?php else: ?>
                                <strong><?= esc($row['name']) ?></strong>
                            <?php endif ?>
                            <?php if (isset($collection['subtitleView'])): ?>
                                <?= view($collection['subtitleView'], ['row' => $row], ['saveData' => false]) ?>
                            <?php else: ?>
                                <small class="record-name-subtitle"><?= esc($row['subtitle']) ?></small>
                            <?php endif ?>
                        </div>
                    <?php endif ?>
                    <?php if ($row['cells'] !== []): ?>
                        <dl>
                            <?php foreach ($row['cells'] as $index => $cell): ?>
                                <div>
                                    <dt><?= esc(workspace_text($collection['columns'][$index])) ?></dt>
                                    <dd><?= $defaultCells[$rowKey][$index] ?? view($collection['cellViews'][$index], ['recordCell' => $cell], ['saveData' => false]) ?></dd>
                                </div>
                            <?php endforeach ?>
                        </dl>
                    <?php endif ?>
                    <?php if (empty($collection['readOnly']) && ! empty($row['actions'])): ?>
                        <div class="record-actions">
                                    <?= view('components/record_actions', [
                                        'actions' => $row['actions'], 'recordName' => $row['name'],
                                        'forceActionMenu' => $collection['forceActionMenu'] ?? false,
                                    ], ['saveData' => false]) ?>
                        </div>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>

<?php if (is_array($recordCell)): ?>
    <?php if (isset($recordCell['badge'], $recordCell['tone'])): ?>
        <span class="badge employee-status-badge" data-status-tone="<?= esc($recordCell['tone'], 'attr') ?>"><?= esc($recordCell['badge']) ?></span>
    <?php elseif (isset($recordCell['badge'])): ?>
        <span class="badge <?= ! empty($recordCell['active']) ? 'status-active' : 'badge-neutral' ?>"><?= esc($recordCell['badge']) ?></span>
    <?php elseif (isset($recordCell['date'])): ?>
        <?php if (isset($recordCell['statusLabel'], $recordCell['statusTone'])): ?>
            <span class="record-cell-date-status">
                <time datetime="<?= esc($recordCell['date'], 'attr') ?>"><?= esc(display_date($recordCell['dateLabel'] ?? $recordCell['date'])) ?></time>
                <span class="badge employee-status-badge" data-status-tone="<?= esc($recordCell['statusTone'], 'attr') ?>">
                    <?= esc($recordCell['statusLabel']) ?>
                </span>
            </span>
        <?php else: ?>
            <time datetime="<?= esc($recordCell['date'], 'attr') ?>"><?= esc(display_date($recordCell['dateLabel'] ?? $recordCell['date'])) ?></time>
        <?php endif ?>
    <?php elseif (isset($recordCell['groups'])): ?>
        <dl class="record-cell-groups">
            <?php foreach ($recordCell['groups'] as $group => $actions): ?>
                <div>
                    <dt><?= esc($group) ?></dt>
                    <dd>
                        <?php foreach ($actions as $action): ?>
                            <span class="badge badge-neutral"><?= esc($action) ?></span>
                        <?php endforeach ?>
                    </dd>
                </div>
            <?php endforeach ?>
        </dl>
    <?php elseif ($recordCell !== []): ?>
        <span class="record-cell-tags">
            <?php foreach ($recordCell as $tag): ?><span class="badge badge-neutral"><?= esc($tag) ?></span><?php endforeach ?>
        </span>
    <?php else: ?>
        <span class="muted">—</span>
    <?php endif ?>
<?php elseif ($recordCell === '' || $recordCell === null): ?>
    <span class="muted">—</span>
<?php else: ?>
    <span class="record-cell-text"><?= esc($recordCell) ?></span>
<?php endif ?>

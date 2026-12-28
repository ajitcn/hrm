<?php if ($balanceRows === []): ?>
    <p class="empty-state">No leave types are configured yet.</p>
<?php else: ?>
    <ul class="self-leave-balance-list">
        <?php foreach ($balanceRows as $row): ?>
            <li>
                <h3><?= esc($row['name']) ?><?php if ($row['archived']): ?> <span class="badge badge-neutral">Archived</span><?php endif ?></h3>
                <?php if ($row['available'] === null): ?>
                    <p class="self-leave-untracked">No balance required</p>
                <?php else: ?>
                    <dl class="self-leave-balance-values">
                        <div class="self-leave-available"><dt>Days available</dt><dd><?= esc($row['available']) ?></dd></div>
                        <div class="self-leave-posted"><dt>Days posted</dt><dd><?= esc($row['posted']) ?></dd></div>
                        <div class="self-leave-held"><dt>Days held for review</dt><dd><?= esc($row['pending']) ?></dd></div>
                    </dl>
                <?php endif ?>
                <?php foreach ($row['expiring'] as $date => $days): ?>
                    <p class="self-leave-expiry"><?= esc($days) ?> days expiring <time datetime="<?= esc($date, 'attr') ?>"><?= esc(display_date($date)) ?></time></p>
                <?php endforeach ?>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
<?php if ($ledger !== []): ?>
    <details class="self-leave-ledger">
        <summary>Recent balance history</summary>
        <ul class="history">
            <?php foreach ($ledger as $entry): ?>
                <li><strong><?= esc($entry['type_name'] . ' · ' . $entry['days'] . ' days') ?></strong>
                    <span><?= esc($entry['label']) ?> · <time datetime="<?= esc(substr($entry['created_at'], 0, 10), 'attr') ?>"><?= esc($entry['dateLabel']) ?></time></span>
                </li>
            <?php endforeach ?>
        </ul>
    </details>
<?php endif ?>

<section class="card record-panel confidential-case-activity<?= empty($showTimeline) ? '' : ' case-review-timeline' ?>">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => $heading, 'icon' => 'clock']], ['saveData' => false]) ?>
    <?php if ($events === []): ?>
        <p class="empty-state"><?= esc(workspace_text('No events recorded.')) ?></p>
    <?php else: ?>
        <ol class="history">
            <?php foreach ($events as $event): ?>
                <li>
                    <div class="case-event-heading">
                        <strong><?= esc($event['label']) ?></strong>
                        <time datetime="<?= esc($event['instant'], 'attr') ?>"><?= esc(display_date($event['date'])) ?></time>
                    </div>
                    <?php if ($event['status'] !== ''): ?><span class="case-event-status"><?= esc($event['status']) ?></span><?php endif ?>
                    <?php if ($event['audit'] !== ''): ?><span class="case-event-actor"><?= esc($event['audit']) ?></span><?php endif ?>
                    <?php if ($event['note'] !== ''): ?><p class="record-cell-text"><?= esc($event['note']) ?></p><?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
    <?php endif ?>
</section>

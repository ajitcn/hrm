<?php if (! empty($reminders)): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => lang('Notifications.reminders'), 'icon' => 'clock']], ['saveData' => false]) ?>
        <ul class="history">
            <?php foreach ($reminders as $reminder): ?>
                <li><a href="<?= esc($reminder['url'], 'attr') ?>"><?= esc($reminder['label']) ?></a>
                    <?php if (isset($reminder['count'])): ?><span class="badge badge-neutral"><?= (int) $reminder['count'] ?></span><?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $heading, 'meta' => $meta ?? '', 'icon' => 'mail',
        'controls' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/record_status_tabs', ['tabs' => $tabs, 'label' => 'Notification status'], ['saveData' => false]) ?>
    <?php if ($rows === []): ?>
        <p class="empty-state"><?= esc(lang('Notifications.empty')) ?></p>
    <?php else: ?>
        <ul class="history self-notification-list">
            <?php foreach ($rows as $row): ?>
                <li>
                    <header class="heading-row">
                        <div><strong><?= esc($row['title']) ?></strong><small><?= esc($row['time']) ?></small></div>
                        <div class="employee-tags">
                            <?= view('components/record_cell', ['recordCell' => ['badge' => $row['status'], 'tone' => $row['tone']]], ['saveData' => false]) ?>
                            <?php if ($row['policy']): ?>
                                <span class="badge badge-neutral"><?= $row['acknowledged'] ? 'Acknowledged' : 'Policy' ?></span>
                            <?php endif ?>
                        </div>
                    </header>
                    <p class="record-cell-text"><?= esc($row['message']) ?></p>
                    <?php if ($row['action']): ?>
                        <?= form_open($path . '/' . $row['id'] . '/read', [], $row['policy'] ? ['policy_ack' => '1'] : []) ?>
                            <button class="quiet" type="submit"><?= $row['policy'] ? 'Acknowledge policy' : esc(lang('Notifications.markRead')) ?></button>
                        <?= form_close() ?>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if (! empty($deliveryReady)): ?>
    <?= view('App\Modules\Communications\Views\delivery_preferences', $delivery, ['saveData' => false]) ?>
<?php endif ?>

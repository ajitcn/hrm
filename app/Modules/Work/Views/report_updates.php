<?php if ($updates !== []): ?>
    <h3>Linked task updates</h3>
    <ul class="history">
        <?php foreach ($updates as $update): ?>
            <li>
                <strong><?= esc($update['title']) ?> · <?= esc($update['statusLabel']) ?></strong>
                <p class="attendance-work-report"><?= esc($update['note']) ?></p>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

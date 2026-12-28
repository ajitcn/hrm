<?php if ($recordCell === []): ?>
    <span class="muted">—</span>
<?php else: ?>
    <dl class="exit-workpaper-reasons">
        <?php foreach ($recordCell as $label => $reason): ?>
            <div>
                <dt><?= esc($label) ?></dt>
                <dd class="record-cell-text"><?= esc($reason) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
<?php endif ?>

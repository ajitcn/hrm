<?php if (! $recordCell): ?>
    <span class="badge employee-status-badge" data-status-tone="success">Inputs recorded</span>
<?php else: ?>
    <div class="draft-checks">
        <?php foreach ($recordCell as $check): ?>
            <span class="badge employee-status-badge" data-status-tone="warning"><?= esc($check) ?></span>
        <?php endforeach ?>
    </div>
<?php endif ?>

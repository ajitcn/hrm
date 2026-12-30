<?php if (isset($recordCell['value'])): ?>
    <strong class="performance-pay-value"><?= esc($recordCell['value']) ?></strong>
    <small class="record-name-subtitle"><?= esc($recordCell['caption']) ?></small>
<?php else: ?>
    <span class="muted">—</span>
<?php endif ?>

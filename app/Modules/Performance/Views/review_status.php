<?= view('components/record_cell', ['recordCell' => $recordCell['status']], ['saveData' => false]) ?>
<?php if ($recordCell['reviewer'] !== null): ?>
    <small class="record-name-subtitle">Approval by <?= esc($recordCell['reviewer']) ?></small>
<?php endif ?>

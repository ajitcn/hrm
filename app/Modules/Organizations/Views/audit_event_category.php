<span class="audit-event-category">
    <?= view('components/record_cell', ['recordCell' => $row['category']], ['saveData' => false]) ?>
    <?php if ($row['subtitle'] !== $row['category']['badge']): ?>
        <small class="record-name-subtitle"><?= esc($row['subtitle']) ?></small>
    <?php endif ?>
</span>

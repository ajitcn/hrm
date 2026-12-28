<div class="attendance-daily-statuses">
    <?php foreach ($recordCell as $status): ?>
        <?= view('components/record_cell', ['recordCell' => $status], ['saveData' => false]) ?>
    <?php endforeach ?>
</div>

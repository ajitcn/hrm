<?= view('components/record_cell', ['recordCell' => $recordCell], ['saveData' => false]) ?>
<?php if ($recordCell['errors']): ?>
    <ul>
        <?php foreach ($recordCell['errors'] as $message): ?>
            <li><?= esc($message) ?></li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

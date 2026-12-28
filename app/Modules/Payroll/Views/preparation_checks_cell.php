<span class="payroll-input-checks">
    <?php foreach ($recordCell as $check): ?>
        <?= view('components/record_cell', ['recordCell' => $check], ['saveData' => false]) ?>
    <?php endforeach ?>
</span>

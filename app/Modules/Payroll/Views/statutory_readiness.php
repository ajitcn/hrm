<?php ob_start(); ?>
    <?= view('components/record_action', ['recordAction' => [
        'label' => 'Statutory settings', 'href' => $review['settingsUrl'], 'icon' => 'deduction', 'quiet' => true,
    ]], ['saveData' => false]) ?>
<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $review['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?php if ($review['flags'] !== []): ?>
    <section class="card record-panel">
        <h2>Employee applicability to review</h2>
        <ul>
            <?php foreach ($review['flags'] as $flag): ?>
                <li><?= esc($flag) ?></li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>

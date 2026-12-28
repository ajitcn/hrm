<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_action', ['recordAction' => ['label' => 'Back to loans', 'href' => site_url($back), 'quiet' => true]], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Agreement terms', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <?php foreach ($facts as $label => $value): ?><div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div><?php endforeach ?>
    </dl>
</section>
<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $collection], ['saveData' => false]) ?>
<?= view('App\Modules\Payroll\Views\salary_loan_correction', ['changes' => $changes, 'path' => $path], ['saveData' => false]) ?>
<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="loan-installment-<?= $editor['item'] ?>" data-record-editor tabindex="-1">
        <h2>Draft loan recovery</h2>
        <p><?= esc($editor['due'] . ' · ' . $editor['amount']) ?></p>
        <?= form_open($path . '/installments/' . $editor['item'], ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Payroll month')) ?><input name="month" type="text" data-date-picker="month" value="<?= esc($editor['due'], 'attr') ?>" data-min="<?= esc($editor['due'], 'attr') ?>" required></label>
            <div><button type="submit">Draft recovery input</button></div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

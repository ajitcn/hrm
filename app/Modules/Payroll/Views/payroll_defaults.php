<section class="card record-panel payroll-defaults" aria-label="Organization payroll defaults">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Salary defaults · ' . $defaults['period'], 'icon' => 'deduction',
        'meta' => $defaults['summary'],
        'controls' => view('components/record_action', ['recordAction' => [
            'label' => 'Edit PF, ESI & PT defaults', 'href' => '#statutory-defaults', 'icon' => 'edit', 'editor' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($defaults['scheduled']): ?>
        <p class="defaults-scheduled">Newer defaults start in <?= esc($defaults['scheduled']) ?>. Editing opens that version.</p>
    <?php endif ?>
    <div class="default-rules">
        <?php foreach ($defaults['rules'] as $rule): ?>
            <div class="<?= $rule['employer'] ? 'employer-rule' : '' ?>">
                <strong><?= esc($rule['label']) ?></strong>
                <?php if ($rule['coverage']): ?>
                    <?= view('components/record_cell', ['recordCell' => $rule['coverage']], ['saveData' => false]) ?>
                <?php endif ?>
                <span class="default-rate"><?= esc($rule['value']) ?></span>
            </div>
        <?php endforeach ?>
    </div>
    <small>Coverage applies to new salary structures. Employer contributions do not reduce take-home pay. Automatic branch PT slabs take priority.</small>
</section>

<section class="card org-editor payroll-default-editor" id="<?= esc($editor['id'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2><?= esc($editor['title']) ?></h2>
    <p class="muted"><?= esc($editor['hint']) ?></p>
    <?php if (isset($editor['path'])): ?>
    <?= form_open($editor['path'], ['class' => 'stack'], $editor['hidden']) ?>
        <?php if (! empty($editor['scheduled'])): ?>
            <p class="defaults-scheduled">Editing the version starting <?= esc($editor['scheduled']) ?>. Earlier months stay unchanged.</p>
        <?php endif ?>
        <div class="coverage-period">
            <?php if (isset($editor['month'])): ?>
                <label>Effective from
                    <input type="text" name="effective_month" data-date-picker="month"
                        value="<?= esc($editor['month'], 'attr') ?>" data-min="<?= esc($editor['min'], 'attr') ?>"
                        data-max="<?= esc($editor['max'], 'attr') ?>" required>
                </label>
            <?php endif ?>
            <?= view('App\Modules\Payroll\Views\applicability_fields', $editor, ['saveData' => false]) ?>
        </div>
        <?php if (isset($editor['deductionEditor'])): ?>
            <?= view('App\Modules\Payroll\Views\salary_deductions', $editor['deductionEditor'], ['saveData' => false]) ?>
        <?php endif ?>
        <label>Reason for change<input name="reason" maxlength="200" required></label>
        <div class="workspace-actions">
            <button type="button" class="quiet" data-record-editor-close>Cancel</button>
            <button type="submit"><?= esc($editor['button']) ?></button>
        </div>
    <?= form_close() ?>
    <?php endif ?>
</section>

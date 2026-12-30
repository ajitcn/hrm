<div class="payroll-period-controls">
    <?= form_open($preparation['path'], ['method' => 'get', 'class' => 'payroll-period-form', 'aria-label' => 'Change payroll month'], $preparation['monthFields']) ?>
        <label><span>Payroll month</span>
            <input type="text" name="month" data-date-picker="month" value="<?= esc($preparation['period']['month'], 'attr') ?>" required>
        </label>
        <button class="quiet" type="submit">Apply month</button>
    <?= form_close() ?>
    <?php if (isset($preparation['defaultsUrl'])): ?>
        <a class="button quiet" href="<?= esc($preparation['defaultsUrl'], 'attr') ?>">Salary defaults</a>
    <?php endif ?>
</div>

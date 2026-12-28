<section class="card org-editor" id="statutory-propose" data-record-editor tabindex="-1">
    <h2><?= esc($form['title']) ?></h2>
    <?= form_open($path, ['class' => 'stack', 'autocomplete' => 'off', 'data-statutory-policy' => ''], ['request_key' => $form['requestKey']]) ?>
        <fieldset class="stack">
            <legend>Scheme, scope and effective month</legend>
            <div class="field-pair">
                <label><?= esc(workspace_text('Scheme')) ?>
                    <select name="scheme" required>
                        <option value="">Select a scheme</option>
                        <?php foreach ($form['schemes'] as $key => $label): ?>
                            <option value="<?= esc($key, 'attr') ?>"<?= $form['scheme'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label><?= esc(workspace_text('Effective from')) ?><input type="text" data-date-picker="month" name="effective_month" value="<?= esc($form['effective'], 'attr') ?>" required></label>
            </div>
            <label><?= esc(workspace_text('Treatment')) ?>
                <select name="coverage" required>
                    <option value="">Select applicable treatment</option>
                    <?php foreach ($form['treatments'] as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $form['coverage'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <fieldset class="stack" data-statutory-branch>
                <legend>Professional tax jurisdiction</legend>
                <div class="field-pair">
                    <label><?= esc(workspace_text('Branch')) ?>
                        <select name="branch_id">
                            <option value="">Whole company</option>
                            <?php foreach ($form['branches'] as $id => $name): ?>
                                <option value="<?= (int) $id ?>"<?= $form['branch'] === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <label>State or union territory
                        <input name="jurisdiction" maxlength="80" value="<?= esc($form['jurisdiction'], 'attr') ?>">
                    </label>
                </div>
            </fieldset>
        </fieldset>
        <fieldset class="stack">
            <legend>Source and policy terms</legend>
            <label>Official source reference<input name="source_reference" maxlength="250" value="<?= esc($form['reference'], 'attr') ?>" required></label>
            <label>Policy terms or reason for non-applicability
                <textarea name="terms" rows="4" maxlength="4000" aria-describedby="statutory-terms-help" required><?= esc($form['terms']) ?></textarea>
            </label>
            <small id="statutory-terms-help">Record the applicable wage basis, eligibility, rates or slabs, exceptions and rounding from the cited source.</small>
        </fieldset>
        <details class="settings-disclosure"<?= $form['formula'] !== '' ? ' open' : '' ?>>
            <summary>Automatic calculation settings</summary>
            <label>Formula and checked examples (JSON)
                <textarea name="formula" rows="8" maxlength="16000" spellcheck="false"><?= esc($form['formula']) ?></textarea>
            </label>
            <p class="muted">Leave blank for manual reconciliation. The payroll operations guide lists supported fields.</p>
        </details>
        <details class="settings-disclosure" data-statutory-contribution<?= $form['employeeRate'] !== '' || $form['employerRate'] !== '' || $form['wageLimit'] !== '' ? ' open' : '' ?>>
            <summary>Optional PF and ESI percentages and wage limit</summary>
            <div class="field-pair">
                <label>Employee rate (%)
                    <input name="employee_rate" inputmode="decimal" maxlength="8" value="<?= esc($form['employeeRate'], 'attr') ?>">
                </label>
                <label>Employer rate (%)
                    <input name="employer_rate" inputmode="decimal" maxlength="8" value="<?= esc($form['employerRate'], 'attr') ?>">
                </label>
            </div>
            <label>Wage limit (INR)
                <input name="wage_limit" inputmode="decimal" maxlength="11" value="<?= esc($form['wageLimit'], 'attr') ?>">
            </label>
        </details>
        <div class="workspace-actions">
            <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
            <button type="submit"><?= esc(workspace_text('Submit for review')) ?></button>
        </div>
    <?= form_close() ?>
</section>

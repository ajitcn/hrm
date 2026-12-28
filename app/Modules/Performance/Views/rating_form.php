<section class="card org-editor" id="<?= esc($form['id'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2><?= esc($form['title']) ?></h2>
    <?= form_open($path, ['class' => 'stack', 'data-performance-rating' => '', 'autocomplete' => 'off'], [
        'request_key' => $form['key'], 'previous_id' => (string) $form['previous'], 'review_version' => $form['reviewVersion'],
    ]) ?>
        <div class="field-pair">
            <label>Review year<input name="review_year" type="number" min="2000" max="<?= (int) $latestYear ?>"
                value="<?= (int) $form['year'] ?>"<?= $form['previous'] === '' ? '' : ' readonly' ?> required></label>
            <label>Effective payroll month<input name="effective_month" type="text" data-date-picker="month"
                data-min="<?= esc($form['minMonth'], 'attr') ?>" value="<?= esc($form['month'], 'attr') ?>" required></label>
        </div>
        <fieldset class="performance-mark-fields">
            <legend>Performance criteria · 10 marks each</legend>
            <?php foreach ($criteria as $key => $label): ?>
                <label><?= esc($label) ?>
                    <select name="<?= esc($key, 'attr') ?>" data-performance-mark required>
                        <option value="">Select marks</option>
                        <?php for ($mark = 0; $mark <= 10; $mark++): ?>
                            <option value="<?= $mark ?>"<?= (string) ($form['scores'][$key] ?? '') === (string) $mark ? ' selected' : '' ?>><?= $mark ?> / 10</option>
                        <?php endfor ?>
                    </select>
                </label>
            <?php endforeach ?>
        </fieldset>
        <?php if ($routingReady): ?>
            <label>Approval by
                <select name="assigned_reviewer_id">
                    <option value="">Any authorized reviewer</option>
                    <option value="<?= $actor ?>"<?= $selfReviewerEnabled ? ($form['assignedReviewer'] === $actor ? ' selected' : '') : ' disabled' ?>><?= esc($selfReviewerLabel) ?></option>
                    <?php foreach ($reviewerChoices as $id => $label): ?>
                        <option value="<?= (int) $id ?>"<?= $form['assignedReviewer'] === (int) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
                <small><?= $selfReviewerEnabled
                    ? 'Select your own account to approve this submission yourself. Any authorized reviewer uses the shared queue.'
                    : 'Select an eligible reviewer or use the shared approval queue.' ?></small>
            </label>
            <?php if ($form['assignedReviewer'] !== 0 && ! isset($reviewerChoices[$form['assignedReviewer']])
                && ! ($selfReviewerEnabled && $form['assignedReviewer'] === $actor)): ?>
                <p class="muted">The assigned reviewer is unavailable. Choose another reviewer or allow any authorized reviewer.</p>
            <?php endif ?>
        <?php else: ?>
            <p class="muted">Apply the latest database migration to choose a specific reviewer.</p>
        <?php endif ?>
        <?php if ($canSeePay): ?>
            <div class="field-pair">
                <label>Override increment (%)<input name="override_percentage" inputmode="decimal" value="<?= esc($form['override'], 'attr') ?>"></label>
                <label>Reason for override<input name="override_note" maxlength="250" value="<?= esc($form['overrideNote'], 'attr') ?>"></label>
            </div>
        <?php endif ?>
        <dl class="performance-figures" aria-live="polite">
            <div class="performance-colored-figure" data-performance-tone="info"><dt>Score</dt><dd data-performance-score>—</dd></div>
            <div class="performance-colored-figure" data-performance-tone="warning"><dt>Recommended increase</dt><dd data-performance-recommended>—</dd></div>
            <?php if ($canSeePay): ?>
                <div class="performance-colored-figure" data-performance-tone="plan"><dt>Monthly increase</dt><dd data-performance-increase>—</dd></div>
                <div class="performance-colored-figure" data-performance-tone="plan"><dt>Revised monthly pay</dt><dd data-performance-revised>—</dd></div>
            <?php endif ?>
        </dl>
        <label>Rating note<textarea name="rating_note" rows="3" minlength="3" maxlength="250" required><?= esc($form['note']) ?></textarea></label>
        <div class="workspace-actions">
            <button class="quiet" type="button" data-record-editor-close>Cancel</button>
            <button type="submit"><?= $form['previous'] === '' ? 'Submit for approval' : 'Save and send for approval' ?></button>
        </div>
    <?= form_close() ?>
</section>

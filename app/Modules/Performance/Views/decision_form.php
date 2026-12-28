<section class="card org-editor performance-decision-editor" id="performance-decision-<?= (int) $review['id'] ?>" data-record-editor tabindex="-1">
    <h2>Review yearly increment · <?= (int) $review['year'] ?></h2>
    <?= form_open($path . '/' . (int) $review['id'] . '/decision', [
        'class' => 'stack', 'data-performance-decision' => '', 'data-base-minor' => (string) ($review['baseMinor'] ?? ''),
        'data-proposed-bps' => (string) $review['proposedBps'], 'autocomplete' => 'off',
    ], ['review_version' => $review['reviewVersion']]) ?>
        <div class="performance-decision-context">
            <?= view('components/record_cell', ['recordCell' => $review['status']], ['saveData' => false]) ?>
            <p>Effective month <strong><?= esc($review['pay']['Effective month']) ?></strong></p>
        </div>
        <dl class="performance-figures performance-decision-metrics">
            <div class="performance-colored-figure" data-performance-tone="<?= esc($review['scoreTone'], 'attr') ?>">
                <dt>Performance score</dt><dd><?= esc($review['score']) ?></dd>
            </div>
            <div class="performance-colored-figure" data-performance-tone="info">
                <dt>Recommended increase</dt><dd><?= esc($review['recommendation']) ?></dd>
            </div>
            <div class="performance-colored-figure" data-performance-tone="plan">
                <dt>Proposed increase</dt><dd><?= esc($review['pay']['Proposed increment']) ?></dd>
            </div>
        </dl>
        <details class="performance-decision-breakdown">
            <summary>Rating breakdown and notes</summary>
            <dl class="performance-decision-scores">
                <?php foreach ($review['scores'] as $label => $score): ?>
                    <div><dt><?= esc($label) ?></dt><dd><?= esc($score) ?></dd></div>
                <?php endforeach ?>
            </dl>
            <p><strong>Rating note</strong> <?= esc($review['ratingNote']) ?></p>
            <?php if ($review['overrideNote'] !== null): ?>
                <p class="performance-decision-override"><strong>Override reason</strong> <?= esc($review['overrideNote']) ?></p>
            <?php endif ?>
        </details>
        <label>Decision
            <select name="decision" required>
                <option value="">Choose a decision</option>
                <option value="approve">Approve increment</option>
                <?php if ($review['canReturn']): ?><option value="return">Return for changes</option><?php endif ?>
                <option value="reject">Reject increment</option>
            </select>
        </label>
        <p class="performance-decision-rejection">Rejecting closes this yearly review without changing the employee’s salary.</p>
        <div class="stack performance-decision-pay" data-performance-approval>
            <label>Final increase (%)<small>Leave blank to use the proposed percentage.</small><input name="final_percentage" inputmode="decimal"></label>
            <dl class="performance-figures" aria-live="polite">
                <div><dt>Current monthly pay</dt><dd><?= esc($review['pay']['Base monthly pay']) ?></dd></div>
                <div class="performance-colored-figure" data-performance-tone="info"><dt>Monthly increase</dt><dd data-performance-increase><?= esc($review['pay']['Monthly increase']) ?></dd></div>
                <div class="performance-colored-figure" data-performance-tone="success"><dt>Revised monthly pay</dt><dd data-performance-revised><?= esc($review['pay']['Revised monthly pay']) ?></dd></div>
            </dl>
            <?php if ($review['structured']): ?>
                <fieldset class="stack" data-performance-components>
                    <legend>Revised salary structure (<?= esc($currency) ?>)</legend>
                    <?php if ($review['componentBasis'] !== []): ?>
                        <p class="muted">Suggested amounts follow the saved salary split. Edit them as needed. The fixed components must add up to the revised monthly pay.</p>
                    <?php else: ?>
                        <p class="muted">Enter the revised fixed components. They must add up to the revised monthly pay.</p>
                    <?php endif ?>
                    <div class="field-pair">
                        <?php foreach ($components as $key => $label): ?>
                            <label><?= esc($label) ?>
                                <input name="<?= esc($key, 'attr') ?>" inputmode="decimal" data-performance-component
                                    <?php if ($review['componentBasis'] !== []): ?>data-base-component="<?= (int) $review['componentBasis'][$key] ?>"<?php endif ?>>
                            </label>
                        <?php endforeach ?>
                        <label>Revised annual CTC (optional)<input name="annual_ctc" inputmode="decimal"></label>
                    </div>
                    <?php if ($review['componentBasis'] !== []): ?>
                        <button type="button" class="quiet" data-performance-suggest hidden>Use suggested amounts</button>
                    <?php endif ?>
                </fieldset>
            <?php endif ?>
        </div>
        <label>Decision reason<textarea name="decision_note" rows="3" minlength="3" maxlength="250" required></textarea></label>
        <div class="workspace-actions">
            <button class="quiet" type="button" data-record-editor-close>Cancel</button>
            <button type="submit">Save decision</button>
        </div>
    <?= form_close() ?>
</section>

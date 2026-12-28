<div class="employee-section-layout" data-performance-workspace data-performance-currency="<?= esc($currency, 'attr') ?>"
    data-performance-bands="<?= esc(json_encode($bands, JSON_THROW_ON_ERROR), 'attr') ?>"
    <?php if ($canSeePay): ?>data-performance-salaries="<?= esc(json_encode($salaryPreview, JSON_THROW_ON_ERROR), 'attr') ?>"<?php endif ?>>
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?php if ($ratingNotice !== null): ?><p class="feedback" role="status"><?= esc($ratingNotice) ?></p><?php endif ?>
    <details class="card performance-band-guide">
        <summary>Performance score and increment bands</summary>
        <dl class="performance-figures">
            <?php foreach ($bandLabels as $range => $band): ?>
                <div class="performance-colored-figure" data-performance-tone="<?= esc($band['tone'], 'attr') ?>">
                    <dt><?= esc($range) ?></dt><dd><?= esc($band['rate']) ?></dd>
                </div>
            <?php endforeach ?>
        </dl>
    </details>
    <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>

    <?php foreach ($ratingForms as $form): ?>
        <?= view('App\Modules\Performance\Views\rating_form', compact('path', 'form', 'latestYear', 'canSeePay', 'criteria',
            'routingReady', 'reviewerChoices', 'selfReviewerLabel', 'selfReviewerEnabled', 'actor'), ['saveData' => false]) ?>
    <?php endforeach ?>
    <?php foreach ($details as $review): ?>
        <section class="card org-editor" id="performance-review-<?= (int) $review['id'] ?>" data-record-editor tabindex="-1">
            <h2>Annual rating · <?= (int) $review['year'] ?></h2>
            <?= view('components/record_cell', ['recordCell' => $review['status']], ['saveData' => false]) ?>
            <dl class="configuration-facts">
                <?php foreach (['Score' => $review['score'], 'Recommended increase' => $review['recommendation']] + $review['scores'] + $review['pay'] as $label => $value): ?>
                    <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
                <?php endforeach ?>
            </dl>
            <p><?= esc($review['ratingNote']) ?></p>
            <?php if ($review['overrideNote'] !== null): ?><p><strong>Override reason</strong> <?= esc($review['overrideNote']) ?></p><?php endif ?>
            <?php if ($review['decisionDate'] !== null): ?><p class="muted">Decided on <?= esc($review['decisionDate']) ?></p><?php endif ?>
            <?php if ($review['decisionNote'] !== null): ?><p><strong>Decision note</strong> <?= esc($review['decisionNote']) ?></p><?php endif ?>
            <?php if ($review['posted']): ?><p class="muted">Recorded in Salary Structure.</p><?php endif ?>
        </section>
        <?php if ($review['canDecide']): ?>
            <?= view('App\Modules\Performance\Views\decision_form', compact('path', 'review', 'currency', 'components'), ['saveData' => false]) ?>
        <?php endif ?>
    <?php endforeach ?>
</div>

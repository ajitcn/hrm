<div class="employee-section-layout" data-performance-workspace data-performance-currency="<?= esc($currency, 'attr') ?>"
    data-performance-bands="<?= esc(json_encode($bands, JSON_THROW_ON_ERROR), 'attr') ?>"
    <?php if ($canSeePay): ?>data-performance-salaries="<?= esc(json_encode($salaryPreview, JSON_THROW_ON_ERROR), 'attr') ?>"<?php endif ?>>
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?php if ($ratingNotice !== null): ?><p class="feedback" role="status"><?= esc($ratingNotice) ?></p><?php endif ?>
    <?php if ($latestRating !== null): ?>
        <section class="card performance-latest" aria-labelledby="performance-latest-title">
            <header>
                <h2 id="performance-latest-title">Latest rating · <?= (int) $latestRating['year'] ?></h2>
                <?= view('components/record_cell', ['recordCell' => $latestRating['status']], ['saveData' => false]) ?>
                <span>Submitted <?= esc($latestRating['submitted']) ?></span>
            </header>
            <?= view('App\Modules\Performance\Views\scorecard', ['rating' => $latestRating], ['saveData' => false]) ?>
            <footer>
                <span>Recommended increment <strong><?= esc($latestRating['recommendation']) ?></strong></span>
                <?php if ($latestRating['reviewer'] !== null): ?>
                    <span>Approval by <strong><?= esc($latestRating['reviewer']) ?></strong></span>
                <?php endif ?>
                <?php if ($latestRating['canDecide']): ?>
                    <a class="button" href="#performance-decision-<?= (int) $latestRating['id'] ?>" data-editor-trigger>Review increment</a>
                <?php else: ?>
                    <a class="button quiet" href="#performance-review-<?= (int) $latestRating['id'] ?>" data-editor-trigger>View rating</a>
                <?php endif ?>
            </footer>
        </section>
    <?php endif ?>
    <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>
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
    <?php foreach ($ratingForms as $form): ?>
        <?= view('App\Modules\Performance\Views\rating_form', compact('path', 'form', 'latestYear', 'canSeePay', 'criteria',
            'routingReady', 'reviewerChoices', 'selfReviewerLabel', 'selfReviewerEnabled', 'actor'), ['saveData' => false]) ?>
    <?php endforeach ?>
    <?php foreach ($details as $review): ?>
        <section class="card org-editor performance-rating-detail" id="performance-review-<?= (int) $review['id'] ?>" data-record-editor tabindex="-1">
            <h2>Annual rating · <?= (int) $review['year'] ?></h2>
            <?= view('components/record_cell', ['recordCell' => $review['status']], ['saveData' => false]) ?>
            <?= view('App\Modules\Performance\Views\scorecard', ['rating' => $review], ['saveData' => false]) ?>
            <dl class="performance-figures">
                <div class="performance-colored-figure" data-performance-tone="info">
                    <dt>Recommended increase</dt><dd><?= esc($review['recommendation']) ?></dd>
                </div>
                <?php foreach ($review['pay'] as $label => $value): ?>
                    <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
                <?php endforeach ?>
            </dl>
            <p><strong>Rating note</strong> <?= esc($review['ratingNote']) ?></p>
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

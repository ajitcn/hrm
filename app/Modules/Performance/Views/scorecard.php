<div class="performance-scorecard">
    <div class="performance-score-total performance-colored-figure" data-performance-tone="<?= esc($rating['scoreTone'], 'attr') ?>">
        <span>Overall score</span>
        <strong><?= (int) $rating['percentage'] ?>%</strong>
        <span><?= (int) $rating['marks'] ?> / 50 marks</span>
    </div>
    <dl class="performance-measures">
        <?php foreach ($rating['breakdown'] as $criterion): ?>
            <div>
                <dt title="<?= esc($criterion['description'], 'attr') ?>"><?= esc($criterion['label']) ?></dt>
                <dd>
                    <progress aria-label="<?= esc($criterion['description'], 'attr') ?>" max="10" value="<?= (int) $criterion['marks'] ?>"></progress>
                    <span><?= (int) $criterion['marks'] ?> / 10</span>
                </dd>
            </div>
        <?php endforeach ?>
    </dl>
</div>

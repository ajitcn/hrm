<div class="attendance-review-punch" data-punch-direction="<?= esc($recordCell['direction'], 'attr') ?>">
    <?php if ($recordCell['recorded'] !== null): ?>
        <time class="attendance-review-recorded" datetime="<?= esc($recordCell['recorded']['instant'], 'attr') ?>"><?= esc($recordCell['recorded']['label']) ?></time>
    <?php else: ?>
        <span class="attendance-review-no-punch">No punch</span>
    <?php endif ?>
    <?php if ($recordCell['approved'] !== null): ?>
        <small class="attendance-review-approved"><span>Approved</span> <time datetime="<?= esc($recordCell['approved']['instant'], 'attr') ?>"><?= esc($recordCell['approved']['label']) ?></time></small>
    <?php endif ?>
</div>

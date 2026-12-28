<div class="document-queue-date">
    <time datetime="<?= esc($recordCell['date'], 'attr') ?>"><?= esc(display_date($recordCell['date'])) ?></time>
    <?php if ($recordCell['timing'] !== ''): ?>
        <small class="muted"><?= esc($recordCell['timing']) ?></small>
    <?php endif ?>
</div>

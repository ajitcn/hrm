<span class="attendance-history-fact"<?= isset($recordCell['measure']) ? ' data-attendance-measure="' . esc($recordCell['measure'], 'attr') . '"' : '' ?><?= isset($recordCell['title']) ? ' title="' . esc($recordCell['title'], 'attr') . '"' : '' ?>>
    <strong><?= esc($recordCell['primary']) ?></strong>
    <?php if ($recordCell['secondary'] !== ''): ?><small><?= esc($recordCell['secondary']) ?></small><?php endif ?>
</span>

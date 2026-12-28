<dl class="attendance-dashboard-facts attendance-punch-summary">
    <?php foreach ($punches as $punch): ?>
        <div data-clock-action="<?= esc($punch['direction'], 'attr') ?>">
            <dt><?= esc($punch['label']) ?></dt>
            <?php if ($punch['event'] === null): ?>
                <dd aria-label="No recorded time">--:--</dd>
            <?php else: ?>
                <dd>
                    <time datetime="<?= esc($punch['event']['instant'], 'attr') ?>"><?= esc($punch['event']['timeLabel']) ?></time>
                    <?php if ($punch['event']['tone'] === 'violet'): ?><small>Approved time</small><?php endif ?>
                </dd>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</dl>

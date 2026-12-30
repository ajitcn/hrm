<dl class="compensation-facts">
    <?php foreach ($facts as $fact): ?>
        <div data-pay-tone="<?= esc($fact['tone'], 'attr') ?>">
            <dt><?= esc($fact['label']) ?></dt>
            <dd><?= esc($fact['value']) ?></dd>
        </div>
    <?php endforeach ?>
</dl>

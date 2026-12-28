<?php if ($metrics !== []): ?>
    <dl class="payroll-metrics">
        <?php foreach ($metrics as $label => $value): ?>
            <div data-payroll-tone="<?= esc($tones[$label] ?? 'neutral', 'attr') ?>">
                <?php if (isset($links[$label])): ?>
                    <dt><a href="<?= esc($links[$label], 'attr') ?>"><?= esc($label) ?></a></dt>
                <?php else: ?>
                    <dt><?= esc($label) ?></dt>
                <?php endif ?>
                <dd><?= esc((string) $value) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
<?php endif ?>

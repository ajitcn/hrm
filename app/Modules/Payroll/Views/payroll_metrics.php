<?php if ($metrics !== []): ?>
    <dl class="payroll-metrics">
        <?php foreach ($metrics as $label => $value): ?>
            <div data-payroll-tone="<?= esc($tones[$label] ?? 'neutral', 'attr') ?>">
                <?php if (isset($links[$label])): ?>
                    <dt><a href="<?= esc($links[$label], 'attr') ?>"<?= ($selectedMetric ?? null) === $label ? ' aria-current="true"' : '' ?>><?php if (isset($metricIcons[$label])): ?>
                        <?= view('components/icon', ['icon' => $metricIcons[$label]], ['saveData' => false]) ?>
                    <?php endif ?><?= esc($label) ?></a></dt>
                <?php else: ?>
                    <dt><?= esc($label) ?></dt>
                <?php endif ?>
                <dd><?= esc((string) $value) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
<?php endif ?>

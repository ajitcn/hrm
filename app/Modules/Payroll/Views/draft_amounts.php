<?php if (! $recordCell): ?>
    <span class="muted">—</span>
<?php else: ?>
    <div class="draft-amounts">
        <?php foreach ($recordCell as $label => $amount): ?>
            <span data-amount="<?= esc($label, 'attr') ?>">
                <?php if ($label !== 'Fixed'): ?><small><?= esc($label) ?></small><?php endif ?>
                <?= esc($amount) ?>
            </span>
        <?php endforeach ?>
    </div>
<?php endif ?>

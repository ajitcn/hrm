<dl class="self-profile-facts<?= empty($wideLastFact) ? '' : ' self-profile-facts-wide-last' ?>">
    <?php foreach ($facts as $label => $value): ?>
        <div>
            <dt><?= esc($label) ?></dt>
            <dd<?= $value === '' ? ' class="muted"' : '' ?>><?= esc($value === '' ? 'Not recorded' : $value) ?></dd>
        </div>
    <?php endforeach ?>
</dl>

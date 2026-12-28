<div class="settings-scope">
    <dl>
        <?php foreach ($fields as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <?php if ($readOnly): ?>
        <span class="badge employee-status-badge" data-status-tone="warning">Read-only history</span>
    <?php endif ?>
</div>

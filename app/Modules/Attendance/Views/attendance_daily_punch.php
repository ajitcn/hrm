<span class="attendance-daily-punch<?= $recordCell['label'] === null || ! empty($recordCell['pending']) ? ' muted' : '' ?>"
    data-punch-direction="<?= esc($recordCell['direction'], 'attr') ?>"><?= esc($recordCell['label'] ?? '—') ?></span>

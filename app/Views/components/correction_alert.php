<div class="correction-alert" role="status">
    <a href="<?= esc($href, 'attr') ?>">
        <strong class="correction-count"><?= (int) $count ?></strong>
        <span><?= esc($label) ?></span>
        <span aria-hidden="true">→</span>
    </a>
    <label><input type="checkbox"> Pause blinking</label>
</div>

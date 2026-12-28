<section class="page-help-content" id="page-help" data-record-editor tabindex="-1">
    <h2><?= esc($pageGuide['title']) ?></h2>
    <ol class="page-help-steps">
        <?php foreach ($pageGuide['steps'] as $label => $description): ?>
            <li>
                <strong><?= esc($label) ?></strong>
                <p><?= esc($description) ?></p>
            </li>
        <?php endforeach ?>
    </ol>
    <?php if ($pageGuide['note'] !== null): ?>
        <p class="page-help-note"><?= esc($pageGuide['note']) ?></p>
    <?php endif ?>
</section>

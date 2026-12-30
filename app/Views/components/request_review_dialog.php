<section class="card org-editor request-review-dialog" id="<?= esc($reviewDialog['id'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2><?= esc($reviewDialog['title'] ?? 'HR review') ?></h2>
    <p class="muted"><?= esc($reviewDialog['context']) ?></p>
    <dl class="self-correction-notes">
        <?php foreach ($reviewDialog['notes'] as $label => $note): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($note) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <?php if (isset($reviewDialog['detailsUrl'])): ?>
        <div class="workspace-actions">
            <?= view('components/record_action', ['recordAction' => [
                'label' => 'Open full request', 'href' => $reviewDialog['detailsUrl'], 'quiet' => true,
            ]], ['saveData' => false]) ?>
        </div>
    <?php endif ?>
</section>

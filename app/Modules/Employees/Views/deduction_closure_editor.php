<section class="card org-editor" id="close-plan-<?= esc($plan['id'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2>Review and close deduction plan</h2>
    <?= form_open($path, ['class' => 'stack'], ['action' => 'close-deduction', 'plan_id' => $plan['id']] + $returnFields) ?>
        <?php if (! empty($plan['employee'])): ?><p><?= esc($plan['employee']) ?></p><?php endif ?>
        <p><strong><?= esc($plan['label']) ?></strong> · <?= esc($plan['description']) ?></p>
        <dl class="configuration-facts">
            <div><dt>Scheduled monthly amount</dt><dd><?= esc($plan['monthly']) ?></dd></div>
            <div><dt>Scheduled total</dt><dd><?= esc($plan['total']) ?></dd></div>
        </dl>
        <button type="submit">Close plan</button>
    <?= form_close() ?>
</section>

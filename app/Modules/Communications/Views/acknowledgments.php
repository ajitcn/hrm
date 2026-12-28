<section class="card record-panel announcement-policy-context">
    <?php ob_start(); ?>
        <?= view('components/record_cell', ['recordCell' => ['badge' => $summary['status'], 'tone' => $summary['tone']]], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Policy details', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <div class="announcement-receipt-total"><dt>Recorded acknowledgments</dt><dd><?= (int) $totalAcknowledgments ?></dd></div>
        <div><dt>Audience</dt><dd><?= esc($summary['audience']) ?></dd></div>
        <div><dt>Publish time</dt><dd><?= esc($summary['time']) ?></dd></div>
    </dl>
</section>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>

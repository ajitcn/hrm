<header class="correction-identity">
    <div>
        <h3><?= esc($request['typeLabel']) ?></h3>
        <p class="correction-meta">
            <time datetime="<?= esc($request['work_date'], 'attr') ?>">
                <?= esc($request['dateLabel']) ?>
            </time>
            <span>Submitted <?= esc($request['submittedLabel']) ?></span>
        </p>
    </div>
    <?= view('components/record_cell', ['recordCell' => ['badge' => $request['personalStatus'], 'tone' => $request['statusTone']]], ['saveData' => false]) ?>
</header>
<?= view('App\Modules\Attendance\Views\correction_comparison', ['request' => $request], ['saveData' => false]) ?>
<dl class="self-correction-notes">
    <div><dt><?= esc($request['reasonLabel']) ?></dt><dd><?= esc($request['reason']) ?></dd></div>
    <?php if ($request['decision_reason'] !== null): ?>
        <div class="correction-review-note" data-review-tone="<?= esc($request['statusTone'], 'attr') ?>">
            <dt>HR review note</dt>
            <dd><?= esc($request['decision_reason']) ?></dd>
            <?php if ($request['decisionTime'] !== null): ?>
                <dd class="correction-decision-time"><?= esc($request['decisionTime']) ?></dd>
            <?php endif ?>
        </div>
    <?php endif ?>
</dl>

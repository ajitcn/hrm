<?php if (isset($workflow['stageData']['workbook'])): ?>
    <?php ob_start(); ?>
<?php elseif (isset($workflow['stageData']['draft'])): ?>
    <details class="draft-guide">
        <summary>Payroll steps · <?= esc($workflow['status']) ?></summary>
<?php endif ?>
<section class="card pay-guide" aria-label="Process Payroll">
    <header>
        <strong><?= esc($workflow['stageData']['preparation']['label'] ?? $workflow['month']) ?> · <?= esc($workflow['stageData']['preparation']['branchLabel'] ?? 'All branches') ?></strong>
        <span class="badge employee-status-badge" data-status-tone="<?= $workflow['locked'] ? 'success' : 'info' ?>"><?= esc($workflow['status']) ?></span>
        <?php if ($workflow['summary']): ?>
            <a class="pay-summary-link" href="<?= esc($workflow['summary']['href'], 'attr') ?>">Employee pay summary</a>
        <?php endif ?>
        <?php if (isset($workflow['stageData']['preparation'])): ?>
            <?= view('App\Modules\Payroll\Views\payroll_period_controls', [
                'preparation' => $workflow['stageData']['preparation'],
            ], ['saveData' => false]) ?>
        <?php endif ?>
    </header>
    <nav aria-label="Monthly payroll steps">
        <ol class="pay-stage-track">
            <?php foreach ($workflow['phases'] as $phase): ?>
                <li>
                    <?php if ($phase['active']): ?>
                        <strong aria-current="true"><b><?= (int) $phase['number'] ?></b><?= esc($phase['title']) ?></strong>
                    <?php elseif ($phase['href']): ?>
                        <a href="<?= esc($phase['href'], 'attr') ?>"><b><?= (int) $phase['number'] ?></b><?= esc($phase['title']) ?></a>
                    <?php else: ?>
                        <span aria-disabled="true" title="Complete the preceding steps first">
                            <b><?= (int) $phase['number'] ?></b><?= esc($phase['title']) ?>
                        </span>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
        <?php if ($workflow['currentSteps']): ?>
            <ol class="pay-stage-steps">
                <?php foreach ($workflow['currentSteps'] as $step): ?>
                    <li>
                        <?php if ($step['href'] !== null): ?>
                            <a href="<?= esc($step['href'], 'attr') ?>"<?= $step['current'] ? ' aria-current="step"' : '' ?>><?= esc($step['label']) ?></a>
                        <?php else: ?>
                            <span aria-disabled="true" title="Complete the preceding steps first"><?= esc($step['label']) ?></span>
                        <?php endif ?>
                    </li>
                <?php endforeach ?>
            </ol>
        <?php endif ?>
    </nav>
    <footer>
        <?php if (! empty($workflow['stageData']['preparation']['period']['branch'])): ?>
            <small class="pay-scope-note">Branch filters change the list only. Payroll runs cover all branches.</small>
        <?php endif ?>
        <?php if (! empty($workflow['stageData']['preparation']['quickStart'])): ?>
            <?php if ($workflow['stageData']['preparation']['quickStart']['ended']): ?>
                <p>Check salaries and any adjustments below. Prepare all branches together, then review payable days.</p>
            <?php else: ?>
                <p>Save a draft now. Payable days can be reviewed after the payroll month ends.</p>
            <?php endif ?>
            <?= view('components/record_action', ['recordAction' => [
                'label' => $workflow['stageData']['preparation']['quickStart']['label'], 'href' => '#prepare-month', 'icon' => 'calendar', 'editor' => true,
            ]], ['saveData' => false]) ?>
        <?php else: ?>
            <p><?= esc($workflow['detail']) ?></p>
            <?php if ($workflow['resume']): ?>
                <a class="button" href="<?= esc($workflow['resume']['href'], 'attr') ?>">Continue to <?= esc($workflow['resume']['label']) ?></a>
            <?php endif ?>
        <?php endif ?>
    </footer>
</section>
<?php if (isset($workflow['stageData']['workbook'])): ?>
    <?php $workflow['stageData']['worksheetGuide'] = ob_get_clean(); ?>
<?php elseif (isset($workflow['stageData']['draft'])): ?>
    </details>
<?php endif ?>
<?= view($workflow['stageView'], $workflow['stageData'] + ['base' => $base, 'action' => $action, 'periodInGuide' => true], ['saveData' => false]) ?>

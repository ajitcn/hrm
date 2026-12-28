<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?>Confidential case #<?= (int) $case['id'] ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
<div class="workspace-actions">
    <?php if ($primaryCaseAction !== null): ?>
        <?= view('components/record_action', ['recordAction' => $primaryCaseAction], ['saveData' => false]) ?>
        <?= view('components/action_popup', [
            'actions' => $casePageActions,
            'actionLabel' => 'More actions',
            'triggerLabel' => 'More actions',
        ], ['saveData' => false]) ?>
    <?php else: ?>
        <?= view('components/record_actions', ['actions' => $casePageActions], ['saveData' => false]) ?>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?= view('App\Modules\Cases\Views\case_detail', [
    'case' => $case, 'statusBadge' => $statusBadge, 'category' => $category, 'caseText' => $caseText,
    'submitted' => $submitted, 'reporter' => $reporter, 'path' => $path, 'evidenceAccessNote' => $evidenceAccessNote,
    'history' => $history, 'files' => $files, 'canAttach' => $canAttach, 'caseActions' => $caseActions,
    'reviewerLayout' => false,
], ['saveData' => false]) ?>
<?= $this->endSection() ?>

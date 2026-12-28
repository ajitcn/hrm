<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Probation status',
            'controls' => view('components/record_actions', [
                'actions' => $editor['actions'] ?? [], 'recordName' => 'probation review',
            ], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
        <?php if ($state['start'] === ''): ?>
            <p class="empty-state">No probation period is configured for this employee.</p>
        <?php else: ?>
            <dl class="configuration-facts">
                <div><dt><?= esc(workspace_text('Status')) ?></dt><dd><?= esc($state['label']) ?></dd></div>
                <div><dt><?= esc(workspace_text('Start date')) ?></dt><dd><?= view('components/record_cell', ['recordCell' => ['date' => $state['start']]], ['saveData' => false]) ?></dd></div>
                <?php if ($state['confirmedOn'] !== ''): ?>
                    <div><dt>Confirmed on</dt><dd><?= view('components/record_cell', ['recordCell' => ['date' => $state['confirmedOn']]], ['saveData' => false]) ?></dd></div>
                <?php else: ?>
                    <div><dt><?= esc(workspace_text('Review date')) ?></dt><dd><?= view('components/record_cell', ['recordCell' => ['date' => $state['deadline']]], ['saveData' => false]) ?></dd></div>
                <?php endif ?>
            </dl>
        <?php endif ?>
    </section>

    <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>
</div>

<?php if ($editor !== null): ?>
    <?= view('App\Modules\Employees\Views\probation_decision_editors', compact('editor'), ['saveData' => false]) ?>
<?php endif ?>

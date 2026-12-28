<?php if (count($actions) === 1 && empty($forceActionMenu)): ?>
    <?= view('components/record_action', ['recordAction' => reset($actions)], ['saveData' => false]) ?>
<?php elseif ($actions !== []): ?>
    <?= view('components/action_popup', [
        'actions' => $actions,
        'actionLabel' => workspace_text('Actions for') . ' ' . $recordName,
    ], ['saveData' => false]) ?>
<?php endif ?>

<?php if (is_string($recordCell)): ?>
    <p class="role-access-summary"><?= esc($recordCell) ?></p>
<?php elseif ($recordCell['visible'] === []): ?>
    <span class="role-access-summary muted">No permissions selected</span>
<?php else: ?>
    <div class="role-access-groups">
        <?= view('components/record_cell', ['recordCell' => ['groups' => $recordCell['visible']]], ['saveData' => false]) ?>
        <?php if ($recordCell['additional'] !== []): ?>
            <details class="role-access-more"<?= $recordCell['expandAdditional'] ? ' open' : '' ?>>
                <summary>
                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                    <?= esc($recordCell['additionalLabel']) ?>
                </summary>
                <?= view('components/record_cell', ['recordCell' => ['groups' => $recordCell['additional']]], ['saveData' => false]) ?>
            </details>
        <?php endif ?>
    </div>
<?php endif ?>

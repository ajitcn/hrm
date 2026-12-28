<details class="employee-actions" data-employee-actions>
    <summary class="button quiet action-button employee-action-trigger" title="Employee actions"
        aria-label="<?= esc('Actions for ' . $employee['name'], 'attr') ?>">
        <?= view('components/icon', ['icon' => 'more'], ['saveData' => false]) ?>
    </summary>
    <ul id="<?= esc($recordKey . '-actions-' . $layout, 'attr') ?>" class="employee-action-menu">
        <?php foreach ($shortcuts as $link): ?>
            <li>
                <a href="<?= esc($link['href'], 'attr') ?>">
                    <?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?>
                    <?= esc($link['label']) ?>
                </a>
            </li>
        <?php endforeach ?>
        <li class="employee-action-more">
            <a href="<?= esc(site_url($detailPath), 'attr') ?>">
                <?= view('components/icon', ['icon' => 'arrow'], ['saveData' => false]) ?>
                <?= esc(workspace_text($shortcuts === [] ? 'View profile' : 'More actions')) ?>
            </a>
        </li>
    </ul>
</details>

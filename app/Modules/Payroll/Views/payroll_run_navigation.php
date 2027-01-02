<?php if (empty($inline)): ?>
<details class="payroll-version-links" open>
<summary>Links for this draft and attendance version</summary>
<?php endif ?>
<nav class="card payroll-run-navigation" aria-label="Payroll run steps">
    <span class="payroll-run-period"><?= esc($runNavigation['period']) ?></span>
    <ol>
        <?php foreach ($runNavigation['steps'] as $step): ?>
            <li>
                <?php if ($step['href'] !== null): ?>
                    <a href="<?= esc($step['href'], 'attr') ?>"<?= $step['current'] ? ' aria-current="step"' : '' ?>><?= esc($step['label']) ?></a>
                <?php else: ?>
                    <span aria-current="step"><?= esc($step['label']) ?></span>
                <?php endif ?>
            </li>
        <?php endforeach ?>
    </ol>
</nav>
<?php if (empty($inline)): ?>
</details>
<?php endif ?>

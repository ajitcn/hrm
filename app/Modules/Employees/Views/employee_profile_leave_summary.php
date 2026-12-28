<header class="employee-leave-header">
    <span class="employee-leave-header-icon">
        <?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?>
    </span>
    <div class="employee-leave-header-title">
        <h3><?= esc($leaveProfile['heading']) ?></h3>
        <p class="muted"><?= esc($leaveProfile['description']) ?></p>
    </div>
    <?php if (isset($leaveProfile['action'])): ?>
        <?= view('components/record_action', ['recordAction' => $leaveProfile['action']], ['saveData' => false]) ?>
    <?php endif ?>
</header>
<?php if ($leaveProfile['rows'] !== []): ?>
    <dl class="employee-leave-totals" aria-label="Leave totals">
        <?php foreach ($leaveProfile['totals'] as $total): ?>
            <div data-leave-tone="<?= esc($total['tone'], 'attr') ?>">
                <dt><?= esc($total['label']) ?></dt>
                <dd><?= esc($total['value']) ?></dd>
            </div>
        <?php endforeach ?>
    </dl>
<?php endif ?>

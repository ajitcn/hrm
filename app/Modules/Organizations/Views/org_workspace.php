<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc($pageTitle) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?><?= esc($pageDescription) ?><?= $this->endSection() ?>
<?= $this->section('workspace_class') ?><?= esc($workspaceClass ?? '', 'attr') ?><?= $this->endSection() ?>
<?php if (isset($org)): ?>
    <?= $this->section('organization_workspace') ?><?= $organizationBase ?><?= $this->endSection() ?>
    <?= $this->section('organization_menu') ?>
        <?= view('components/navigation', $organizationMenu, ['saveData' => false]) ?>
    <?= $this->endSection() ?>
    <?= $this->section('organization_name') ?><?= esc(plain_label($org['name'])) ?><?= $this->endSection() ?>
<?php endif ?>
<?php if ($pageActions !== []): ?>
    <?= $this->section('page_actions') ?>
        <div class="workspace-actions">
            <?= view('components/record_action', ['recordAction' => $pageActions[0]], ['saveData' => false]) ?>
            <?php if (count($pageActions) > 1): ?>
                <?= view('components/action_popup', [
                    'actions' => array_slice($pageActions, 1), 'actionLabel' => workspace_text('More actions'),
                    'triggerLabel' => workspace_text('More actions'),
                ], ['saveData' => false]) ?>
            <?php endif ?>
        </div>
    <?= $this->endSection() ?>
<?php endif ?>
<?= $this->section('workspace') ?>
<?php if (isset($featureView)): ?>
    <?php if (isset($settingsNavigation) && ! $settingsNavigation['hub']): ?>
        <?= view('App\Modules\Organizations\Views\settings_context', ['settingsNavigation' => $settingsNavigation], ['saveData' => false]) ?>
    <?php endif ?>
    <?php if (! empty($workspaceTabs)): ?>
        <?php if (($workspaceClass ?? '') === 'attendance-leave-workspace'): ?>
            <?= view('App\Modules\Organizations\Views\attendance_leave_navigation', ['links' => $workspaceTabs, 'label' => $workspaceTabsLabel], ['saveData' => false]) ?>
        <?php elseif (($workspaceClass ?? '') === 'payroll-workspace'): ?>
            <?= view('App\Modules\Payroll\Views\payroll_navigation', ['tabs' => $workspaceTabs, 'label' => $workspaceTabsLabel], ['saveData' => false]) ?>
        <?php else: ?>
            <?= view('components/record_status_tabs', ['tabs' => $workspaceTabs, 'label' => $workspaceTabsLabel], ['saveData' => false]) ?>
        <?php endif ?>
    <?php endif ?>
    <?= view($featureView, $featureData + ['settingsNavigation' => $settingsNavigation ?? null], ['saveData' => false]) ?>
<?php else: ?>
    <section class="org-overview-group" aria-label="Available organizations">
        <?php if ($organizations === []): ?>
            <p class="org-organization-empty">No organizations assigned.</p>
        <?php else: ?>
            <ul class="org-organization-list">
                <?php foreach ($organizations as $item): ?>
                    <li>
                        <a class="org-overview-module" href="<?= esc(site_url('organization/' . $item['id'] . '/overview'), 'attr') ?>">
                            <span class="org-overview-icon"><?= view('components/icon', ['icon' => 'building']) ?></span>
                            <span><strong><?= esc(plain_label($item['name'])) ?></strong><small><?= esc($item['timezone']) ?></small></span>
                            <?= view('components/icon', ['icon' => 'chevron']) ?>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
<?php endif ?>
<?= $this->endSection() ?>

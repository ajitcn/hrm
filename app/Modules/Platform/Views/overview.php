<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('Overview')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?>Manage tenants, organizations, and administrator access across the platform.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <div class="workspace-actions" data-page-action-group>
        <?= view('components/record_action', ['recordAction' => $primaryAction], ['saveData' => false]) ?>
        <?php if ($inviteAction !== null): ?>
            <?= view('components/record_action', ['recordAction' => $inviteAction], ['saveData' => false]) ?>
        <?php endif ?>
    </div>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<section class="platform-overview-metrics" aria-label="Platform totals">
    <?php foreach ($metrics as $metric): ?>
        <a class="dashboard-metric" data-tone="<?= esc($metric['tone'], 'attr') ?>" href="<?= esc($metric['href'], 'attr') ?>">
            <span class="dashboard-metric-icon"><?= view('components/icon', ['icon' => $metric['icon']], ['saveData' => false]) ?></span>
            <strong><?= esc($metric['count']) ?></strong>
            <small><?= esc($metric['label']) ?></small>
        </a>
    <?php endforeach ?>
</section>

<div class="platform-overview-panels">
    <section class="card record-panel" aria-labelledby="platform-organizations-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Recent organizations', 'headingId' => 'platform-organizations-heading',
            'controls' => view('components/record_action', ['recordAction' => $allOrganizations], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
        <?php if ($organizationRows === []): ?>
            <p class="empty-state">No organizations have been added.</p>
        <?php else: ?>
            <ul class="platform-overview-list">
                <?php foreach ($organizationRows as $row): ?>
                    <li>
                        <div>
                            <a href="<?= esc($row['href'], 'attr') ?>"><?= esc($row['name']) ?></a>
                            <small><?= esc($row['tenant']) ?> · <?= esc($row['country']) ?></small>
                        </div>
                        <?= view('components/record_cell', ['recordCell' => $row['status']], ['saveData' => false]) ?>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>

    <section class="card record-panel" aria-labelledby="platform-invitations-heading">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Pending invitations', 'headingId' => 'platform-invitations-heading',
            'controls' => view('components/record_action', ['recordAction' => $allInvitations], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
        <?php if ($invitationRows === []): ?>
            <p class="empty-state">No pending organization admin invitations.</p>
        <?php else: ?>
            <ul class="platform-overview-list platform-invitation-list">
                <?php foreach ($invitationRows as $row): ?>
                    <li>
                        <div>
                            <a href="<?= esc($row['href'], 'attr') ?>"><?= esc($row['email']) ?></a>
                            <small><?= esc($row['organization']) ?></small>
                        </div>
                        <small>Expires <time datetime="<?= esc($row['expires']['value'], 'attr') ?>"><?= esc($row['expires']['label']) ?></time></small>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>
</div>

<section class="card record-panel" aria-labelledby="platform-activity-heading">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Recent activity', 'headingId' => 'platform-activity-heading',
        'controls' => view('components/record_action', ['recordAction' => $auditAction], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($activity === []): ?>
        <p class="empty-state">No administration activity to show.</p>
    <?php else: ?>
        <ul class="platform-overview-list">
            <?php foreach ($activity as $event): ?>
                <li>
                    <div><strong><?= esc($event['label']) ?></strong><small><?= esc($event['scope']) ?></small></div>
                    <small><time datetime="<?= esc($event['time']['value'], 'attr') ?>"><?= esc($event['time']['label']) ?></time></small>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
<?= $this->endSection() ?>

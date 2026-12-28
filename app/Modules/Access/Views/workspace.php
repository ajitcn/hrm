<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc($detail ? $branches[0]['name'] : 'My branches') ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?><?= esc($detail ? $branches[0]['company_name'] : 'Open a branch assigned to your account.') ?><?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?php if (session()->getFlashdata('invite_accepted')): ?><p class="feedback" role="status"><?= esc(workspace_text('Invitation accepted.')) ?></p><?php endif ?>
<section class="card record-panel">
    <?php if ($detail): ?>
        <?php ob_start(); ?>
            <?= view('components/record_action', ['recordAction' => ['label' => 'All assigned branches', 'href' => site_url('workspace/branches'), 'quiet' => true]], ['saveData' => false]) ?>
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Branch details', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
        <dl><dt><?= esc(workspace_text('Company')) ?></dt><dd><?= esc($branches[0]['company_name']) ?></dd><dt><?= esc(workspace_text('Time zone')) ?></dt><dd><?= esc($branches[0]['timezone']) ?></dd></dl>
    <?php else: ?>
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Assigned branches']], ['saveData' => false]) ?>
        <?php if ($branches === []): ?>
            <p class="empty-state">You don’t have an active branch assignment. <a href="<?= esc(site_url('invitation'), 'attr') ?>">Accept an invitation</a></p>
        <?php else: ?>
            <ul class="record-grid">
                <?php foreach ($branches as $item): ?>
                    <li><a class="record-tile" href="<?= esc(site_url('workspace/branches/' . $item['id']), 'attr') ?>"><?= view('components/icon', ['icon' => 'building']) ?><div><strong><?= esc($item['name']) ?></strong><p><?= esc($item['company_name']) ?></p></div><?= view('components/icon', ['icon' => 'arrow']) ?></a></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    <?php endif ?>
</section>
<?= $this->endSection() ?>

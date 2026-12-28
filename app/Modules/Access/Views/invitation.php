<?php $signedIn = auth()->loggedIn(); ?>
<?= $this->extend($signedIn ? 'workspace_shell' : 'App\Modules\Access\Views\auth_shell') ?>
<?= $this->section($signedIn ? 'page_title' : 'title') ?><?= esc(workspace_text('Accept invitation')) ?><?= $this->endSection() ?>
<?= $this->section($signedIn ? 'workspace' : 'auth_form') ?>
    <?php if ($signedIn): ?><div class="card invitation-panel"><?php else: ?><h1><?= esc(workspace_text('Accept invitation')) ?></h1><?php endif ?>
    <?php if ($error = session()->getFlashdata('invite_error')): ?><p class="feedback error" role="alert"><?= esc($error) ?></p><?php endif ?>
    <?php if (! auth()->loggedIn()): ?>
        <p class="muted">Already have a New Roots account? <a href="<?= esc(site_url('login'), 'attr') ?>"><?= esc(workspace_text('Sign in')) ?></a> first, then return here.</p>
    <?php endif ?>
    <form class="stack" action="<?= esc(site_url('invitation'), 'attr') ?>" method="post">
        <?= csrf_field() ?>
        <label><?= esc(workspace_text('Invitation code')) ?><input name="code" required maxlength="64" spellcheck="false" autocomplete="off"></label>
        <?php if (! auth()->loggedIn()): ?>
            <label><?= esc(workspace_text('New account password')) ?><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <?php endif ?>
        <button type="submit"><?= esc(workspace_text('Accept invitation')) ?></button>
    </form>
    <?php if ($signedIn): ?></div><?php endif ?>
<?= $this->endSection() ?>

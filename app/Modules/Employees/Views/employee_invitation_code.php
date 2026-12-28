<?php if ($code ??= session()->getFlashdata('invite_code')): ?>
    <section class="card">
        <h2><?= esc(workspace_text('Employee invitation code')) ?></h2>
        <p>Share this one-time code privately with the employee. It expires in 48 hours.</p>
        <label>Code<input readonly value="<?= esc($code, 'attr') ?>"></label>
        <a href="<?= esc(site_url('invitation'), 'attr') ?>">Open invitation acceptance page</a>
    </section>
<?php endif ?>

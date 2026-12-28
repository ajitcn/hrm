<?= $this->extend('layout') ?>
<?= $this->section('content') ?>
<?php $authBrand = $this->renderSection('auth_brand'); ?>
<div class="auth-shell<?= auth()->loggedIn() ? ' auth-shell-inline' : ($authBrand === '' ? '' : ' auth-shell-login') ?>">
    <?php if (! auth()->loggedIn()): ?>
        <?= $authBrand === '' ? $this->include('components/auth_intro') : $authBrand ?>
    <?php endif ?>
    <section class="card sign-in"><?= $this->renderSection('auth_form') ?></section>
</div>
<?= $this->endSection() ?>

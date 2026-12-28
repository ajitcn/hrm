<nav class="page-tabs training-page-tabs" aria-label="Training pages">
    <a href="<?= esc(site_url($trainingPath), 'attr') ?>"<?= $active === 'assignments' ? ' aria-current="page"' : '' ?>>Assignments</a>
    <a href="<?= esc(site_url($trainingPath . '/courses'), 'attr') ?>"<?= $active === 'courses' ? ' aria-current="page"' : '' ?>>Course catalog</a>
</nav>

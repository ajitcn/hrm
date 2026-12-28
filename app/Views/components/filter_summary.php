<summary class="button quiet filter-summary">
    <?= view('components/icon', ['icon' => 'search']) ?>
    <span><?= esc(lang('Workspace.filters')) ?></span>
    <span class="badge badge-neutral" data-active-filter-count
        data-count-template="<?= esc(lang('Workspace.activeFilters', ['%count%']), 'attr') ?>"
        aria-live="polite"><?= esc(lang('Workspace.activeFilters', [(int) $activeFilterCount])) ?></span>
    <?php if (! empty($context)): ?><span class="filter-context"><?= esc($context) ?></span><?php endif ?>
    <?= view('components/icon', ['icon' => 'chevron']) ?>
</summary>

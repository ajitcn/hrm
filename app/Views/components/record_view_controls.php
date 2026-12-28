<div class="org-view-controls" role="group" aria-label="<?= esc(lang('Workspace.viewMode'), 'attr') ?>" hidden>
    <button type="button" data-org-view="list" aria-pressed="true" title="<?= esc(lang('Workspace.listView'), 'attr') ?>"><?= view('components/icon', ['icon' => 'list']) ?><span><?= esc(lang('Workspace.list')) ?></span></button>
    <button type="button" data-org-view="cards" aria-pressed="false" title="<?= esc(lang('Workspace.cardView'), 'attr') ?>"><?= view('components/icon', ['icon' => 'grid']) ?><span><?= esc(lang('Workspace.cards')) ?></span></button>
</div>

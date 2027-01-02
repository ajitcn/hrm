<?php
use App\Services\WebRelease;

$signedIn = auth()->loggedIn();
$user = $signedIn ? auth()->user() : null;
$platform = \App\Modules\Access\Services\AdminAccess::platform($user);
$path = trim(uri_string(), '/');
$title = workspace_text(plain_label(strip_tags($this->renderSection('title'))));
$organizationMenu = $this->renderSection('organization_menu');
$organizationName = $this->renderSection('organization_name');
$organizationWorkspace = $this->renderSection('organization_workspace');
$workspaceMenu = $organizationMenu;
$workspace = null;
if ($signedIn) {
    if ($organizationWorkspace !== '') {
        $workspace = ['scope' => $organizationWorkspace, 'label' => 'Organization', 'roots' => [$organizationWorkspace . '/']];
    } else {
        $workspace = (new \App\Modules\Access\Services\WorkspaceNavigation())->forAccount((int) $user->id, $platform, $path);
        $workspaceMenu = view('components/navigation', ['sections' => $workspace['sections']], ['saveData' => false]);
    }
}
$accountName = $user ? ($user->username ?: $user->email) : '';
$referenceLanguage = $signedIn ? \App\Modules\Access\Services\ReferenceLanguage::forAccountMenu() : null;
$pageGuide = (new \App\Services\PageHelp())->guide($path, service('request')->getGet('view'));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title) ?> | New Roots MyHr</title>
    <meta name="theme-color" content="#103a37">
    <meta name="apple-mobile-web-app-title" content="NR MYHR">
    <meta name="hrm-release" content="<?= esc(WebRelease::version(), 'attr') ?>">
    <link rel="manifest" href="<?= esc(base_url('manifest.webmanifest'), 'attr') ?>">
    <link rel="apple-touch-icon" href="<?= esc(WebRelease::url('icons/apple-touch-icon.png'), 'attr') ?>">
    <meta name="hrm-csrf-field" content="<?= esc(csrf_token(), 'attr') ?>">
    <meta name="hrm-csrf-token" content="<?= esc(csrf_hash(), 'attr') ?>">
    <meta name="hrm-sign-in-url" content="<?= esc(site_url('login'), 'attr') ?>">
    <link rel="icon" type="image/png" href="<?= esc(WebRelease::url('icons/icon-192.png'), 'attr') ?>">
    <?= view('components/theme_script', [], ['saveData' => false]) ?>
    <link rel="stylesheet" href="<?= esc(WebRelease::url('hrm.css'), 'attr') ?>">
    <meta name="hrm-editor-close" content="<?= esc(lang('Workspace.close'), 'attr') ?>">
    <meta name="hrm-form-feedback" content="<?= esc(json_encode(lang('Workspace.formFeedback'), JSON_THROW_ON_ERROR), 'attr') ?>">
    <script type="importmap"><?= WebRelease::importMap() ?></script>
    <script defer src="<?= esc(WebRelease::url('hrm-pwa.js'), 'attr') ?>"></script>
    <script type="module" src="<?= esc(WebRelease::url('hrm-forms.js'), 'attr') ?>"></script>
</head>
<body class="<?= $signedIn ? 'app-page' : 'auth-page' ?>">
    <a class="skip-link" href="#main-content"><?= esc(lang('Workspace.skip')) ?></a>
    <?= view('components/pwa_status', [], ['saveData' => false]) ?>
    <div class="<?= $signedIn ? 'app-frame' : 'guest-frame' ?>" data-hrm-shell<?php if ($workspace !== null): ?>
        data-record-view-key="<?= esc('hrm-record-view:' . base_url() . ':' . $user->id, 'attr') ?>"
        data-workspace-scope="<?= esc($workspace['scope'], 'attr') ?>"
        data-workspace-roots="<?= esc(json_encode($workspace['roots'], JSON_THROW_ON_ERROR), 'attr') ?>"
    <?php endif ?>>
        <?php if ($signedIn): ?>
            <aside class="rail" id="desktop-sidebar">
                <a class="brand" href="<?= esc(site_url('/'), 'attr') ?>" aria-label="New Roots HR workspace">
                    <?= view('components/brand_art', [], ['saveData' => false]) ?>
                </a>
                <nav class="module-nav" aria-label="Workspace modules">
                    <?= $workspaceMenu ?>
                </nav>
            </aside>
        <?php endif ?>
        <div class="app-content">
            <?php if ($signedIn): ?>
                <header class="topbar">
                    <button class="rail-toggle" type="button" aria-label="Collapse sidebar" aria-controls="desktop-sidebar" aria-expanded="true" title="Collapse sidebar"><?= view('components/icon', ['icon' => 'menu']) ?></button>
                    <details class="mobile-nav">
                        <summary><?= view('components/icon', ['icon' => 'menu']) ?><span class="menu-open-label"><?= esc(lang('Workspace.menu')) ?></span><span class="menu-close-label"><?= esc(lang('Workspace.closeMenu')) ?></span></summary>
                        <dialog class="mobile-drawer" aria-label="<?= esc(lang('Workspace.menu'), 'attr') ?>">
                            <div class="mobile-drawer-head">
                                <img src="<?= esc(WebRelease::url('icons/icon-192.png'), 'attr') ?>" width="36" height="36" alt="">
                                <strong>New Roots MyHr</strong>
                                <button type="button" class="quiet" data-drawer-close aria-label="<?= esc(lang('Workspace.closeMenu'), 'attr') ?>">
                                    <?= view('components/icon', ['icon' => 'close']) ?>
                                </button>
                            </div>
                        </dialog>
                        <nav class="module-nav" aria-label="Mobile workspace modules">
                            <?= $workspaceMenu ?>
                        </nav>
                    </details>
                    <a class="mobile-brand" href="<?= esc(site_url('/'), 'attr') ?>" aria-label="New Roots HR workspace">
                        <?= view('components/brand_art', ['compact' => true], ['saveData' => false]) ?>
                    </a>
                    <div class="topbar-context">
                        <?php if ($organizationName !== ''): ?>
                            <a class="org-header-switch" title="Switch organization" href="<?= esc(site_url('organization'), 'attr') ?>"><?= $organizationName ?></a>
                        <?php else: ?>
                            <span><?= esc($workspace['label']) ?></span>
                        <?php endif ?>
                        <span class="<?= $organizationName !== '' ? 'organization-divider' : '' ?>" aria-hidden="true">/</span><strong><?= esc($title) ?></strong>
                    </div>
                    <button type="button" class="quiet find-trigger" data-find-trigger hidden aria-label="Search pages and employees" title="Search (Ctrl K)">
                        <?= view('components/icon', ['icon' => 'search']) ?><span>Search</span>
                    </button>
                    <dialog class="workspace-finder" aria-label="Workspace search" data-finder>
                        <div class="finder-head">
                            <input type="search" aria-label="Search" placeholder="Find a page or employee" autocomplete="off" autofocus>
                            <button type="button" class="quiet" data-find-close>Close</button>
                        </div>
                        <div data-find-results></div>
                    </dialog>
                    <?= view('components/page_help_trigger', [], ['saveData' => false]) ?>
                    <?= view('components/theme_toggle', [], ['saveData' => false]) ?>
                    <details class="account-menu">
                        <summary aria-label="<?= esc(lang('Workspace.account'), 'attr') ?>"><span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($accountName, 0, 1))) ?></span><span class="account-label"><?= esc($platform ? 'Super Admin' : lang('Workspace.account')) ?></span></summary>
                        <div class="account-panel">
                            <p><?= esc($accountName) ?></p>
                            <?= view('components/pwa_actions', [], ['saveData' => false]) ?>
                            <a class="button quiet" href="<?= esc(site_url('account/email'), 'attr') ?>">
                                <?= view('components/icon', ['icon' => 'mail']) ?> Change email
                            </a>
                            <a class="button quiet" href="<?= esc(site_url('account/password'), 'attr') ?>">
                                <?= view('components/icon', ['icon' => 'key']) ?> Change password
                            </a>
                            <form method="post" action="<?= esc(site_url('workspace/language'), 'attr') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="path" value="<?= esc($path, 'attr') ?>">
                                <label>
                                    <span>Reference language <span class="badge badge-neutral"
                                        data-reference-language="<?= esc($referenceLanguage['code'], 'attr') ?>"><?= esc($referenceLanguage['label']) ?></span></span>
                                    <select name="locale" aria-describedby="reference-language-hint">
                                        <?php foreach ($referenceLanguage['options'] as $code => $label): ?>
                                            <option value="<?= esc($code, 'attr') ?>"<?= $referenceLanguage['code'] === $code ? ' selected' : '' ?>><?= esc($label) ?></option>
                                        <?php endforeach ?>
                                    </select>
                                </label>
                                <small id="reference-language-hint" class="muted">For reference only. The workspace uses English.</small>
                                <button class="quiet" type="submit">Save language tag</button>
                            </form>
                            <form method="post" action="<?= esc(site_url('logout'), 'attr') ?>" data-hrm-sign-out>
                                <?= csrf_field() ?>
                                <button class="quiet" type="submit"><?= view('components/icon', ['icon' => 'exit']) ?> <?= esc(lang('Workspace.signOut')) ?></button>
                            </form>
                        </div>
                    </details>
                </header>
            <?php else: ?>
                <div class="guest-theme-control">
                    <?= view('components/page_help_trigger', [], ['saveData' => false]) ?>
                    <?= view('components/theme_toggle', [], ['saveData' => false]) ?>
                </div>
            <?php endif ?>
            <main id="main-content" class="main" tabindex="-1">
                <?= $this->renderSection('content') ?>
                <?= view('components/page_help', ['pageGuide' => $pageGuide], ['saveData' => false]) ?>
            </main>
        </div>
    </div>
</body>
</html>

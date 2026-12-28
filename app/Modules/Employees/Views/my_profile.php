<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My profile')) ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?= view('components/record_action', ['recordAction' => [
        'label' => 'Request contact change', 'href' => '#profile-request-form', 'icon' => 'edit', 'editor' => true,
    ]], ['saveData' => false]) ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<div class="self-profile">
    <section class="card record-panel self-profile-summary" aria-labelledby="self-profile-name">
        <div class="self-profile-identity">
            <img class="self-profile-portrait" src="<?= esc($photoUrl, 'attr') ?>" alt="" width="82" height="82">
            <div class="self-profile-person">
                <h2 id="self-profile-name"><?= esc($name) ?></h2>
                <div class="self-profile-workplace">
                    <?php if ($designation !== ''): ?><strong><?= esc($designation) ?></strong><?php endif ?>
                    <span><?= esc($company) ?></span>
                </div>
            </div>
            <?= view('components/record_action', ['recordAction' => [
                'label' => 'Update photo', 'href' => '#photo-form', 'icon' => 'edit', 'editor' => true, 'quiet' => true,
            ]], ['saveData' => false]) ?>
        </div>
        <dl class="self-profile-overview">
            <div class="self-profile-number">
                <dt><?= view('components/icon', ['icon' => 'profile'], ['saveData' => false]) ?> Employee number</dt>
                <dd<?= $employeeNumber === '' ? ' class="muted"' : '' ?>><?= esc($employeeNumber === '' ? 'Not recorded' : $employeeNumber) ?></dd>
            </div>
            <?php foreach ($summary as $fact): ?>
                <div>
                    <dt><?= view('components/icon', ['icon' => $fact['icon']], ['saveData' => false]) ?> <?= esc($fact['label']) ?></dt>
                    <dd<?= $fact['value'] === '' ? ' class="muted"' : '' ?>><?= esc($fact['value'] === '' ? 'Not recorded' : $fact['value']) ?></dd>
                </div>
            <?php endforeach ?>
        </dl>
    </section>

    <nav class="self-profile-jump" aria-label="Profile sections">
        <?php foreach ($sections as $link): ?>
            <a href="#<?= esc($link['id'], 'attr') ?>" data-profile-tone="<?= esc($link['tone'], 'attr') ?>"<?= ! empty($link['pending']) ? ' aria-label="' . esc($link['label'] . ', ' . $link['pending'] . ' awaiting review', 'attr') . '"' : '' ?>>
                <span class="self-profile-icon"><?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?></span>
                <span class="self-profile-link-label"><?= esc($link['label']) ?></span>
                <?php if (! empty($link['pending'])): ?>
                    <span class="self-profile-count" aria-hidden="true"><?= (int) $link['pending'] ?></span>
                <?php else: ?>
                    <span class="self-profile-jump-arrow"><?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?></span>
                <?php endif ?>
            </a>
        <?php endforeach ?>
    </nav>

    <div class="self-profile-columns">
        <section class="card org-records record-panel" id="my-employment" data-profile-tone="employment" aria-labelledby="my-employment-heading" tabindex="-1">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Employment', 'headingId' => 'my-employment-heading', 'icon' => 'building',
            ]], ['saveData' => false]) ?>
            <?= view('App\Modules\Employees\Views\self_profile_facts', ['facts' => $employment], ['saveData' => false]) ?>
            <h3>Work schedule</h3>
            <?= view('App\Modules\Employees\Views\self_profile_facts', ['facts' => $schedule], ['saveData' => false]) ?>
            <?php if ($history !== []): ?>
                <details class="self-profile-employment-history">
                    <summary><?= esc(workspace_text('Employment history')) ?></summary>
                    <ol class="self-profile-history">
                        <?php foreach ($history as $event): ?>
                            <li>
                                <strong><?= esc($event['label']) ?></strong>
                                <time datetime="<?= esc($event['date'], 'attr') ?>"><?= esc($event['dateLabel']) ?></time>
                            </li>
                        <?php endforeach ?>
                    </ol>
                </details>
            <?php endif ?>
        </section>
        <section class="card org-records record-panel" id="my-contact" data-profile-tone="contact" aria-labelledby="my-contact-heading" tabindex="-1">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Personal and contact details', 'headingId' => 'my-contact-heading', 'icon' => 'profile',
            ]], ['saveData' => false]) ?>
            <?= view('App\Modules\Employees\Views\self_profile_facts', ['facts' => $contact, 'wideLastFact' => true], ['saveData' => false]) ?>
            <h3>Personal details</h3>
            <?= view('App\Modules\Employees\Views\self_profile_facts', ['facts' => $personal], ['saveData' => false]) ?>
            <h3>Emergency contact</h3>
            <?= view('App\Modules\Employees\Views\self_profile_facts', ['facts' => $emergency], ['saveData' => false]) ?>
        </section>

        <section class="card org-records record-panel" id="my-documents" data-profile-tone="documents" aria-labelledby="my-documents-heading" tabindex="-1">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'My documents', 'headingId' => 'my-documents-heading', 'icon' => 'file',
            ]], ['saveData' => false]) ?>
            <?php if ($documents === []): ?>
                <p class="empty-state">You have no shared documents.</p>
            <?php else: ?>
                <ul class="self-profile-records">
                    <?php foreach ($documents as $document): ?>
                        <li>
                            <span class="self-profile-icon"><?= view('components/icon', ['icon' => 'file'], ['saveData' => false]) ?></span>
                            <div class="self-profile-record-main">
                                <strong><?= esc($document['name']) ?></strong>
                                <?php if ($document['expiry'] !== null): ?>
                                    <small>Expiry <time datetime="<?= esc($document['expiry'], 'attr') ?>"><?= esc($document['expiryLabel']) ?></time></small>
                                <?php endif ?>
                            </div>
                            <div class="self-profile-record-actions">
                                <?= view('components/record_cell', ['recordCell' => $document['status']], ['saveData' => false]) ?>
                                <?= view('components/record_action', ['recordAction' => [
                                    'label' => 'Download PDF', 'href' => $document['href'], 'icon' => 'file', 'quiet' => true, 'compact' => true,
                                ]], ['saveData' => false]) ?>
                            </div>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </section>
        <section class="card org-records record-panel" id="my-profile-requests" data-profile-tone="requests" aria-labelledby="my-profile-requests-heading" tabindex="-1">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Profile requests', 'headingId' => 'my-profile-requests-heading', 'icon' => 'audit',
                'meta' => $pendingCount > 0 ? $pendingCount . ' awaiting review' : null,
            ]], ['saveData' => false]) ?>
            <?php if ($requests === []): ?>
                <p class="empty-state"><?= esc(workspace_text('No profile requests yet.')) ?></p>
            <?php else: ?>
                <ul class="self-profile-records">
                    <?php foreach ($requests as $request): ?>
                        <li id="<?= esc($request['anchor'], 'attr') ?>">
                            <div class="self-profile-record-main">
                                <strong><?= esc($request['fields'] === '' ? 'Contact change' : $request['fields']) ?></strong>
                                <small>Submitted <time datetime="<?= esc($request['submitted']['iso'], 'attr') ?>"><?= esc($request['submitted']['label']) ?></time></small>
                                <?php if ($request['reviewed'] !== null): ?>
                                    <small>Reviewed <time datetime="<?= esc($request['reviewed']['iso'], 'attr') ?>"><?= esc($request['reviewed']['label']) ?></time></small>
                                <?php endif ?>
                            </div>
                            <?= view('components/record_cell', ['recordCell' => $request['status']], ['saveData' => false]) ?>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </section>
    </div>
</div>

<?= view('App\Modules\Employees\Views\photo_form', ['url' => 'my-profile/photo', 'title' => 'Update profile photo'], ['saveData' => false]) ?>
<section class="card org-editor" id="profile-request-form" data-record-editor tabindex="-1">
    <h2>Request a contact detail change</h2>
    <?= form_open('my-profile', ['class' => 'stack']) ?>
        <?php foreach ($formSections as $heading => $fields): ?>
            <fieldset class="self-profile-form-group">
                <legend><?= esc($heading) ?></legend>
                <div class="field-pair">
                    <?php foreach ($fields as $field => $label): ?>
                        <label><?= esc($label) ?>
                            <input name="<?= esc($field, 'attr') ?>" value="<?= esc($profile[$field] ?? '', 'attr') ?>"<?= str_ends_with($field, 'phone') ? ' type="tel"' : '' ?>>
                        </label>
                    <?php endforeach ?>
                </div>
            </fieldset>
        <?php endforeach ?>
        <div class="workspace-actions">
            <button type="button" class="quiet" data-record-editor-close>Cancel</button>
            <button type="submit"><?= esc(workspace_text('Send for review')) ?></button>
        </div>
    <?= form_close() ?>
</section>
<?= $this->endSection() ?>

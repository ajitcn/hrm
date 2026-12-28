<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(workspace_text('My confidential cases')) ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
<div class="workspace-actions">
    <?= view('components/record_action', ['recordAction' => [
        'label' => 'Submit a case', 'href' => '#case-submit', 'icon' => 'plus', 'editor' => true,
    ]], ['saveData' => false]) ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>

<section class="card org-editor" id="case-submit" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Submit a confidential case')) ?></h2>
    <p class="muted">Authorized confidential case reviewers can read your submission and evidence. You can attach evidence after submitting.</p>
    <?= form_open('my-cases', ['class' => 'stack'], ['request_key' => $submissionKey]) ?>
        <label><?= esc(workspace_text('Category')) ?>
            <select name="category" required>
                <option value=""><?= esc(workspace_text('Choose a category')) ?></option>
                <?php foreach ($categories as $code => $label): ?>
                    <option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label><?= esc(workspace_text('Subject')) ?><input name="subject" maxlength="120" required></label>
        <label><?= esc(workspace_text('Describe your concern')) ?><textarea name="description" maxlength="4000" rows="5" required></textarea></label>
        <button type="submit"><?= esc(workspace_text('Submit case')) ?></button>
    <?= form_close() ?>
</section>
<?= $this->endSection() ?>

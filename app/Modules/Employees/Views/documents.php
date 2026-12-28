<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?php ob_start(); ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'Expiring documents', 'href' => $expiryUrl, 'quiet' => true, 'icon' => 'calendar',
        ]], ['saveData' => false]) ?>
        <?= view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]) ?>
    <?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
</div>

<?php if ($documentActions['create']): ?><section class="card org-editor" id="document-form" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Upload document')) ?></h2>
    <?= form_open_multipart($url, ['class' => 'stack']) ?>
        <label>Document title<input name="title" maxlength="120" required></label>
        <label>PDF file (up to 2 MB)<input type="file" name="document" accept="application/pdf,.pdf" required></label>
        <?= view('App\Modules\Employees\Views\document_metadata_fields', ['categories' => $categories, 'categoryId' => null, 'expiresOn' => null], ['saveData' => false]) ?>
        <button type="submit"><?= esc(workspace_text('Upload document')) ?></button>
    <?= form_close() ?>
</section><?php endif ?>

<?php foreach ($documentEditors as $document): ?>
    <?php if ($document['archived_at'] === null): ?>
        <?php if ($documentActions['update']): ?>
        <section class="card org-editor" id="document-metadata-<?= (int) $document['id'] ?>" data-record-editor tabindex="-1">
            <h2>Edit document details</h2>
            <?= form_open($url, ['class' => 'stack'], ['action' => 'metadata', 'document_id' => (string) $document['id']]) ?>
                <p><?= esc($document['name']) ?></p>
                <?= view('App\Modules\Employees\Views\document_metadata_fields', [
                    'categories' => $categories, 'categoryId' => $document['category_id'], 'expiresOn' => $document['expires_on'],
                ], ['saveData' => false]) ?>
                <button type="submit">Save document details</button>
            <?= form_close() ?>
        </section>
        <?php endif ?>
        <?php if (! $document['legal_hold'] && $documentActions['archive']): ?>
            <section class="card org-editor" id="document-archive-<?= (int) $document['id'] ?>" data-record-editor tabindex="-1">
                <h2>Archive document</h2>
                <?= form_open($url, ['class' => 'stack'], ['action' => 'archive', 'document_id' => (string) $document['id']]) ?>
                    <p>Archiving <?= esc($document['name']) ?> removes access to its download.</p>
                    <button type="submit">Confirm archive</button>
                <?= form_close() ?>
            </section>
        <?php endif ?>
    <?php endif ?>
    <?php if ($documentActions['controls']): ?>
    <section class="card org-editor" id="document-controls-<?= (int) $document['id'] ?>" data-record-editor tabindex="-1">
        <h2>Sharing and retention</h2>
        <?= form_open($url, ['class' => 'stack'], ['action' => 'controls', 'document_id' => (string) $document['id']]) ?>
            <p><?= esc($document['name']) ?></p>
            <?php if ($canShare && $document['archived_at'] === null): ?>
                <label><input type="checkbox" name="employee_visible" value="1"<?= $document['employee_visible'] ? ' checked' : '' ?>> Allow the employee to download this document</label>
            <?php endif ?>
            <label><input type="checkbox" name="legal_hold" value="1"<?= $document['legal_hold'] ? ' checked' : '' ?>> Legal hold</label>
            <label>Retention review date<input type="text" data-date-picker="date" name="retention_review_on" value="<?= esc($document['retention_review_on'] ?? '', 'attr') ?>"></label>
            <button type="submit">Save controls</button>
        <?= form_close() ?>
    </section>
    <?php endif ?>
<?php endforeach ?>

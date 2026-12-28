<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($canCreate && $branches !== []): ?>
    <section class="card org-editor" id="project-new" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Add project')) ?></h2>
        <?= form_open($path, ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Branch')) ?>
                <select name="branch_id" required>
                    <option value="">Select a branch</option>
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"><?= esc($branch['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Project name<input name="name" maxlength="120" required></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Add project')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php foreach ($canUpdate ? $projects : [] as $project): ?>
    <?php if ($project['branch_archived_at'] !== null): ?><?php continue ?><?php endif ?>
    <section class="card org-editor" id="project-<?= (int) $project['id'] ?>" data-record-editor tabindex="-1">
        <h2>Edit project</h2>
        <p class="muted"><?= esc($project['branch_name']) ?></p>
        <?= form_open($path . '/' . $project['id'], ['class' => 'stack'], [
            'revision' => (string) $project['revision'], 'branch_id' => (string) $project['branch_id'],
        ]) ?>
            <label>Project name<input name="name" maxlength="120" value="<?= esc($project['name'], 'attr') ?>" required></label>
            <label><?= esc(workspace_text('Status')) ?>
                <select name="state">
                    <option value="active"<?= $project['archived_at'] === null ? ' selected' : '' ?>><?= esc(workspace_text('Active')) ?></option>
                    <option value="archived"<?= $project['archived_at'] !== null ? ' selected' : '' ?>><?= esc(workspace_text('Archived')) ?></option>
                </select>
            </label>
            <label><?= esc(workspace_text('Reason for change')) ?><textarea name="reason" rows="2" minlength="3" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Save project</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

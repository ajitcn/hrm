<?php foreach ($forms as $form): ?>
    <section class="card org-editor" id="<?= esc($form['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($form['title']) ?></h2>
        <?= form_open($form['path'], ['class' => 'stack'], $form['hidden']) ?>
            <div class="training-editor-context">
                <strong><?= esc($form['name']) ?></strong>
                <p>Recorded Tap In · <?= esc($form['arrival']) ?></p>
                <?php if ($form['departure'] !== null): ?>
                    <p>Recorded Tap Out · <?= esc($form['departure']) ?></p>
                <?php endif ?>
            </div>
            <p>Use the actual times on this work date. <?= $form['direct'] ? 'Saving applies the correction immediately.' : 'Another reviewer must approve the change.' ?></p>
            <div class="workspace-actions">
                <label>Actual Tap In<input type="time" name="in" value="<?= esc($form['in'], 'attr') ?>" required></label>
                <label>Actual Tap Out<input type="time" name="out" value="<?= esc($form['out'], 'attr') ?>" required></label>
            </div>
            <label>Reason<textarea name="reason" rows="3" required maxlength="500"></textarea></label>
            <?php if ($form['leave']): ?>
                <details>
                    <summary>Was this leave or a holiday?</summary>
                    <p>Check <a href="<?= esc($form['leave'], 'attr') ?>">leave requests</a> or the
                        <a href="<?= esc($form['holidays'], 'attr') ?>">branch holiday calendar</a>.
                        Only submit verified working times.</p>
                </details>
            <?php endif ?>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= $form['direct'] ? 'Save correction' : 'Submit for approval' ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

<p class="muted">P · Present &nbsp; A · Absent &nbsp; HD · Half-day &nbsp; WO · Weekly off &nbsp; L · Leave &nbsp; H · Holiday &nbsp; IN · Open &nbsp; ? · Verify</p>
<?= form_open($batchPath, ['class' => 'stack']) ?>
    <div class="month-scroll" tabindex="0" role="region" aria-label="Attendance by employee and date">
        <table class="month-matrix">
            <thead><tr><th scope="col">Employee</th><?php foreach ($days as $day): ?><th scope="col"><?= esc($day) ?></th><?php endforeach ?></tr></thead>
            <tbody>
            <?php foreach ($people as $person): ?>
                <tr><th scope="row"><?= esc($person['name']) ?><small><?= esc($person['branch']) ?></small></th>
                <?php foreach ($person['cells'] as $cell): ?>
                    <td>
                    <?php if ($cell): ?>
                        <a href="<?= esc($cell['href'], 'attr') ?>" title="<?= esc($cell['title'], 'attr') ?>" aria-label="<?= esc($cell['title'], 'attr') ?>"
                           data-status-tone="<?= esc($cell['tone'], 'attr') ?>"<?= $cell['editor'] ? ' data-editor-trigger' : '' ?>><?= esc($cell['text']) ?></a>
                        <?php if ($cell['selection']): ?>
                            <input type="checkbox" name="sessions[]" value="<?= esc($cell['selection'], 'attr') ?>" aria-label="<?= esc('Select ' . $cell['title'], 'attr') ?>">
                        <?php endif ?>
                    <?php else: ?>—<?php endif ?>
                    </td>
                <?php endforeach ?>
                </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <?php if (! $people): ?><p>No matching records.</p><?php endif ?>
    <?php if ($forms): ?>
        <details>
            <summary>Correct selected times</summary>
            <p>Select sessions for one branch and date. Use verified times only. Eligible HR corrections apply immediately. Other changes require review.</p>
            <div class="field-pair">
                <label>Actual Tap In<input type="time" name="in" required></label>
                <label>Actual Tap Out<input type="time" name="out" required></label>
            </div>
            <label>Reason<input name="reason" required maxlength="500"></label>
            <button type="submit" name="batch" value="1">Submit selected corrections</button>
        </details>
    <?php endif ?>
<?= form_close() ?>
<?= view('App\Modules\Attendance\Views\resolution_forms', ['forms' => $forms], ['saveData' => false]) ?>

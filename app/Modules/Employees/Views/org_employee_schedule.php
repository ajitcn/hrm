<?= form_open($action, ['class' => 'stack'], $formFields) ?>
    <p class="muted">Schedule a new assignment from a branch-local date. Existing dated assignments are kept in history.</p>
    <?php if ($isDraft): ?><p class="muted">Assignments carry over when the employee accepts their invitation.</p><?php endif ?>
    <label><?= esc(workspace_text('Effective date')) ?><input type="text" data-date-picker="date" name="effective_date" required></label>
    <div class="field-pair">
        <?php foreach ($fields as $kind => ['label' => $label, 'options' => $options, 'selected' => $selected]): ?>
            <label><?= esc($label) ?><select name="<?= esc($kind, 'attr') ?>_id">
                <option value=""><?= esc(workspace_text('Unassigned')) ?></option>
                <?php foreach ($options as $id => $name): ?>
                    <option value="<?= (int) $id ?>"<?= $selected !== null && (int) $selected === (int) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach ?>
            </select></label>
        <?php endforeach ?>
    </div>
    <label><?= esc(workspace_text('Reason for change')) ?><input name="reason" maxlength="200" required></label>
    <button type="submit">Save work assignment</button>
<?= form_close() ?>
<?php if ($versions !== []): ?>
    <h3><?= esc(workspace_text('Assignment history')) ?></h3>
    <ul class="history">
        <?php foreach ($versions as $version): ?>
            <li><strong><?= esc(display_date($version['effective_date'])) ?> · <?= esc($version['timezone']) ?></strong>
                <?php foreach ($fields as $kind => $field): ?>
                    <span><?= esc($field['label']) ?> · <?= esc($version['assignments'][$kind]['name'] ?? 'Unassigned') ?></span>
                <?php endforeach ?>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>

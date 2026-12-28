<?php
$selected = (string) ($profile[$field] ?? '');
if ($selected !== '' && ! in_array($selected, $choices, true)) {
    $choices[] = $selected;
}
?>
<label><?= esc(workspace_text($caption)) ?><select name="<?= esc($field, 'attr') ?>">
    <option value=""><?= esc(workspace_text('Select one')) ?></option>
    <?php foreach ($choices as $choice): ?>
        <option value="<?= esc($choice, 'attr') ?>"<?= $selected === $choice ? ' selected' : '' ?>><?= esc($field === 'gender' ? workspace_text($choice) : $choice) ?></option>
    <?php endforeach ?>
</select></label>

<div class="field-pair">
    <label><?= esc(workspace_text('First name')) ?><input name="first_name" maxlength="60" value="<?= esc($profile['first_name'] ?? '', 'attr') ?>" required></label>
    <label><?= esc(workspace_text('Last name')) ?><input name="last_name" maxlength="60" value="<?= esc($profile['last_name'] ?? '', 'attr') ?>" required></label>
</div>
<label><?= esc(workspace_text('Middle name')) ?><input name="middle_name" maxlength="60" value="<?= esc($profile['middle_name'] ?? '', 'attr') ?>"></label>
<div class="field-pair">
    <?= view('App\Modules\Employees\Views\org_employee_choice', [
        'profile' => $profile, 'field' => 'gender', 'caption' => 'Gender',
        'choices' => ['Male', 'Female', 'Non-binary', 'Other', 'Prefer not to say'],
    ], ['saveData' => false]) ?>
    <label><?= esc(workspace_text('Date of birth')) ?><input type="text" data-date-picker="date" name="birth_date" value="<?= esc($profile['birth_date'] ?? '', 'attr') ?>"></label>
</div>
<fieldset class="stack onboarding-address">
    <legend><?= esc(workspace_text('Current address')) ?></legend>
    <label><?= esc(workspace_text('Address line 1')) ?><input name="address_1" maxlength="160" value="<?= esc($profile['address_1'] ?? '', 'attr') ?>"></label>
    <label><?= esc(workspace_text('Address line 2')) ?><input name="address_2" maxlength="160" value="<?= esc($profile['address_2'] ?? '', 'attr') ?>"></label>
    <div class="field-pair">
        <label><?= esc(workspace_text('Town or city')) ?><input name="city" maxlength="100" value="<?= esc($profile['city'] ?? '', 'attr') ?>"></label>
        <label><?= esc(workspace_text('State or region')) ?><input name="region" list="employee-regions" autocomplete="address-level1" maxlength="100" value="<?= esc($profile['region'] ?? '', 'attr') ?>"></label>
        <label><?= esc(workspace_text('Country')) ?><input name="country" list="employee-countries" autocomplete="country-name" maxlength="100" value="<?= esc($profile['country'] ?? '', 'attr') ?>"></label>
        <label><?= esc(workspace_text('Postcode')) ?><input name="postcode" maxlength="24" value="<?= esc($profile['postcode'] ?? '', 'attr') ?>"></label>
    </div>
</fieldset>
<label><?= esc(workspace_text('Telephone number')) ?><input type="tel" name="phone" maxlength="32" placeholder="+91" value="<?= esc($profile['phone'] ?? '', 'attr') ?>"></label>
<fieldset class="stack onboarding-address">
    <legend><?= esc(workspace_text('Emergency contact')) ?></legend>
    <div class="field-pair">
        <?= view('App\Modules\Employees\Views\org_employee_choice', [
            'profile' => $profile, 'field' => 'blood_group', 'caption' => 'Blood group (optional)',
            'choices' => $bloodGroups,
        ], ['saveData' => false]) ?>
        <label><?= esc(workspace_text('Name')) ?><input name="emergency_name" maxlength="120" value="<?= esc($profile['emergency_name'] ?? '', 'attr') ?>"></label>
        <label><?= esc(workspace_text('Relationship')) ?><input name="emergency_relationship" maxlength="60" value="<?= esc($profile['emergency_relationship'] ?? '', 'attr') ?>"></label>
    </div>
    <label><?= esc(workspace_text('Phone')) ?><input type="tel" name="emergency_phone" maxlength="32" value="<?= esc($profile['emergency_phone'] ?? '', 'attr') ?>"></label>
</fieldset>

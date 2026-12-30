<div class="field-pair employee-name-fields">
    <label><?= esc(workspace_text('First name')) ?><input name="first_name" maxlength="60" value="<?= esc($profile['first_name'] ?? '', 'attr') ?>" required></label>
    <label><?= esc(workspace_text('Middle name')) ?><input name="middle_name" maxlength="60" value="<?= esc($profile['middle_name'] ?? '', 'attr') ?>"></label>
    <label><?= esc(workspace_text('Last name')) ?><input name="last_name" maxlength="60" value="<?= esc($profile['last_name'] ?? '', 'attr') ?>" required></label>
</div>
<div class="field-pair employee-contact-fields">
    <label>Mobile number
        <input type="tel" name="phone" maxlength="32" placeholder="+91" value="<?= esc($profile['phone'] ?? '', 'attr') ?>">
    </label>
    <?php if ($existing): ?>
        <label><?= isset($employee['user_id']) ? 'Work and sign-in email' : 'Work and invitation email' ?>
            <input type="email" name="work_email" maxlength="254" value="<?= esc($employee['email'] ?? '', 'attr') ?>"<?= ! empty($employee['canChangeLogin']) ? ' required' : ' disabled' ?>>
            <?php if (! empty($employee['canChangeLogin'])): ?>
                <input type="hidden" name="email_version" value="<?= esc($employee['emailVersion'], 'attr') ?>">
                <?php if (isset($employee['user_id'])): ?>
                    <small class="muted">Changing this address signs the employee out. Use the new email with the same password.</small>
                <?php else: ?>
                    <small class="muted">Invitations will use this address. Saving does not grant sign-in access.</small>
                <?php endif ?>
            <?php endif ?>
        </label>
        <?php if (! empty($employee['canChangeLogin']) && ! empty($employee['previousContact'])): ?>
            <label class="check"><input type="checkbox" name="use_previous_contact" value="1">
                Use the saved contact address <?= esc($employee['previousContact']) ?> for work and sign-in
            </label>
        <?php endif ?>
    <?php else: ?>
        <label><?= esc(workspace_text('Work email')) ?><input type="email" name="email" maxlength="254" value="<?= esc($employee['email'] ?? '', 'attr') ?>"<?= ! empty($pendingInvitation) ? ' readonly' : '' ?><?= $editingDraft || $available === [] ? ' required' : '' ?>></label>
        <?php if (! $editingDraft && $available !== []): ?>
            <label><?= esc(workspace_text('Link an existing user instead')) ?><select name="user_id">
                <option value=""><?= esc(workspace_text('Create employee details first')) ?></option>
                <?php foreach ($available as $id => $email): ?><option value="<?= esc($id, 'attr') ?>"><?= esc($email) ?></option><?php endforeach ?>
            </select></label>
        <?php endif ?>
    <?php endif ?>
</div>
<div class="field-pair">
    <?= view('App\Modules\Employees\Views\org_employee_choice', [
        'profile' => $profile, 'field' => 'gender', 'caption' => 'Gender',
        'choices' => ['Male', 'Female', 'Non-binary', 'Other', 'Prefer not to say'],
    ], ['saveData' => false]) ?>
    <label><?= esc(workspace_text('Date of birth')) ?><input type="text" data-date-picker="date" name="birth_date" value="<?= esc($profile['birth_date'] ?? '', 'attr') ?>"></label>
</div>
<details class="employee-form-group">
    <summary><?= esc(workspace_text('Current address')) ?></summary>
    <div class="stack">
        <label><?= esc(workspace_text('Address line 1')) ?><input name="address_1" maxlength="160" value="<?= esc($profile['address_1'] ?? '', 'attr') ?>"></label>
        <label><?= esc(workspace_text('Address line 2')) ?><input name="address_2" maxlength="160" value="<?= esc($profile['address_2'] ?? '', 'attr') ?>"></label>
        <div class="field-pair">
            <label><?= esc(workspace_text('Town or city')) ?><input name="city" maxlength="100" value="<?= esc($profile['city'] ?? '', 'attr') ?>"></label>
            <label><?= esc(workspace_text('State or region')) ?><input name="region" list="employee-regions" autocomplete="address-level1" maxlength="100" value="<?= esc($profile['region'] ?? '', 'attr') ?>"></label>
            <label><?= esc(workspace_text('Country')) ?><input name="country" list="employee-countries" autocomplete="country-name" maxlength="100" value="<?= esc($profile['country'] ?? '', 'attr') ?>"></label>
            <label><?= esc(workspace_text('Postcode')) ?><input name="postcode" maxlength="24" value="<?= esc($profile['postcode'] ?? '', 'attr') ?>"></label>
        </div>
    </div>
</details>
<details class="employee-form-group">
    <summary><?= esc(workspace_text('Emergency contact')) ?></summary>
    <div class="stack">
        <div class="field-pair">
            <?= view('App\Modules\Employees\Views\org_employee_choice', [
                'profile' => $profile, 'field' => 'blood_group', 'caption' => 'Blood group (optional)',
                'choices' => $bloodGroups,
            ], ['saveData' => false]) ?>
            <label><?= esc(workspace_text('Name')) ?><input name="emergency_name" maxlength="120" value="<?= esc($profile['emergency_name'] ?? '', 'attr') ?>"></label>
            <label><?= esc(workspace_text('Relationship')) ?><input name="emergency_relationship" maxlength="60" value="<?= esc($profile['emergency_relationship'] ?? '', 'attr') ?>"></label>
            <label><?= esc(workspace_text('Phone')) ?><input type="tel" name="emergency_phone" maxlength="32" value="<?= esc($profile['emergency_phone'] ?? '', 'attr') ?>"></label>
        </div>
    </div>
</details>

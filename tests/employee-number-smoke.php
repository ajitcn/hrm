<?php

declare(strict_types=1);

$switchCaseActor($orgAdmin);
$autoCompany = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($company, $tenant);
$reserve = $autoCompany['employee_number_prefix'] . ((int) $autoCompany['employee_number_sequence'] + 1);
$createNumberDraft = static function (array $fields) use ($db, $admin, $orgAdmin, $attendanceScope, $allowed): array {
    $input = $fields + ['name' => 'Employee number fixture', 'branch_id' => (string) $allowed];
    (new App\Modules\Employees\Services\EmployeeManagement($db, $input))->save($admin, (int) $orgAdmin->id, $attendanceScope, ['employees']);
    return $db->table('hr_employee_onboarding')->where($attendanceScope + ['email' => $input['email']])->get()->getRowArray();
};
$manualNumberDraft = $createNumberDraft(['email' => 'manual-number-fixture@example.test', 'employee_number' => $reserve]);
$autoDraft = $createNumberDraft(['email' => 'auto-number-fixture@example.test', 'employee_number' => '']);
$numberModel = new App\Modules\Employees\Models\EmployeeNumberModel($db);
$autoOwner = $attendanceScope + ['onboarding_id' => $autoDraft['id']];
$autoNumber = $numberModel->assignedTo($autoOwner)['number'];
check($numberModel->assignedTo($attendanceScope + ['onboarding_id' => $manualNumberDraft['id']])['number'] === $reserve
    && $autoNumber === $autoCompany['employee_number_prefix'] . ((int) $autoCompany['employee_number_sequence'] + 2),
    'Blank employee numbers use the organization sequence and skip an already reserved manual number');
(new App\Modules\Employees\Services\EmployeeManagement($db, [
    'action' => 'edit-draft', 'draft_id' => (string) $autoDraft['id'], 'name' => 'Employee number fixture',
    'branch_id' => (string) $allowed, 'email' => $autoDraft['email'], 'employee_number' => '',
]))->save($admin, (int) $orgAdmin->id, $attendanceScope, ['employees']);
check($numberModel->assignedTo($autoOwner)['number'] === $autoNumber, 'Saving a blank edit preserves the assigned employee number');
$autoInvite = $admin->invite((int) $orgAdmin->id, $company, $allowed, 'employee', $autoDraft['email'], (int) $autoDraft['id']);
$admin->accept($autoInvite, null, bin2hex(random_bytes(16)));
$autoEmployee = $db->table('hr_employee_onboarding')->where($attendanceScope + ['id' => $autoDraft['id']])->get()->getRowArray();
check($numberModel->assignedTo($attendanceScope + ['employee_id' => $autoEmployee['employee_id']])['number'] === $autoNumber,
    'Activation transfers the automatic number without assigning a new number');

$autoCsv = tempnam(WRITEPATH . 'cache', 'hrm-number-');
try {
    file_put_contents($autoCsv, "first_name,last_name,email,branch_id,start_date\nAuto,Import,auto-number-import@example.test,$allowed,2001-09-01\n");
    (new App\Modules\Employees\Services\EmployeeImport($db))->import($attendanceScope, (int) $orgAdmin->id, $autoCsv);
} finally {
    unlink($autoCsv);
}
$importedNumberDraft = $db->table('hr_employee_onboarding')->where($attendanceScope + ['email' => 'auto-number-import@example.test'])->get()->getRowArray();
check($numberModel->assignedTo($attendanceScope + ['onboarding_id' => $importedNumberDraft['id']])['number']
    === $autoCompany['employee_number_prefix'] . ((int) $autoCompany['employee_number_sequence'] + 3), 'Employee imports receive an automatic number');
echo "Passed automatic employee numbers for blank entry, preserved edits, activation, and imports.\n";

<?php

declare(strict_types=1);

use App\Modules\Employees\Controllers\ManagerImportController;
use App\Modules\Employees\Services\EmployeeWorkbook;

$mapping = new ManagerImportController();
$mapping->initController($upload, service('response', null, false), service('logger'));
$upload->setMethod('GET');
check($mapping->index($company + 999)->getStatusCode() === 403, 'Reject unrelated organizations');
$mapping->initController($upload, service('response', null, false), service('logger'));
$sample = $mapping->sample($company);
ob_start();
$sample->sendBody();
file_put_contents($upload->workbookPath, ob_get_clean());
check(count((new EmployeeWorkbook())->rows($upload->workbookPath, true)) === 2, 'Read separate assignment template');
$mapping->initController($upload, service('response', null, false), service('logger'));
$staff = [];
foreach (['A1' => $allowed, 'B2' => $allowed, '003' => $allowed, 'HIDDEN' => $private] as $code => $site) {
    $db->table('hr_employees')->insert($scope + ['name' => "Staff $code", 'branch_id' => $site, 'active' => 1]);
    $staff[$code] = (int) $db->insertID();
    $db->table('hr_employee_numbers')->insert($scope + ['employee_id' => $staff[$code], 'number' => $code]);
}
$reviewMap = static function (array $pairs) use ($mapping, $write, $upload, $company): string {
    $write([EmployeeWorkbook::MANAGER_HEADERS, ...$pairs]);
    $upload->setMethod('POST');
    $mapping->preview($company);
    $upload->setMethod('GET');
    return $mapping->index($company)->getBody();
};
$applyMap = static function (?string $token = null) use ($mapping, $company, $upload): void {
    $token ??= session()->getTempdata('reporting_manager_review')['token'];
    $upload->setMethod('POST')->setGlobal('post', ['token' => $token, 'reason' => 'Synthetic assignment test']);
    $mapping->confirm($company);
};
$managerOf = static fn ($code) => (int) $db->table('hr_employees')->where($scope + ['id' => $staff[$code]])->get()->getRow()->manager_id;
$draftManager = static fn () => (int) $drafts()->where('email', 'one@example.test')->get()->getRow()->manager_id;
$html = $reviewMap([['A1', 'B2'], ['B2', 'A1'], ['003', '003'], ['AB 001', 'HIDDEN'], ['HIDDEN', 'B2']]);
check(str_contains($html, 'already reports') && str_contains($html, 'themselves')
    && str_contains($html, 'Column A must match') && str_contains($html, 'Column B must match')
    && ! str_contains($html, 'Staff HIDDEN') && ! str_contains($html, '/manager-import/confirm'), 'Block cycles, self and hidden branches');
$html = $reviewMap([['A1', 'B2'], ['a1', '003'], ['B2', 'AB 001']]);
check(str_contains($html, 'more than once') && str_contains($html, 'Column B must match'), 'Block duplicate subjects and draft managers');
$applyMap();
check(! $managerOf('A1'), 'Invalid file cannot be applied directly');
$html = $reviewMap([['A1', 'B2'], ['AB 001', 'b2'], ['003', '']]);
check(str_contains($html, 'Apply 2 changes') && str_contains($html, 'Unchanged') && ! $managerOf('A1'), 'Preview accepts blank managers');
$token = session()->getTempdata('reporting_manager_review')['token'];
$applyMap($token);
$applyMap($token);
check($managerOf('A1') === $staff['B2'] && $draftManager() === $staff['B2'], 'Manager assignments apply to active employees and drafts');
check($db->table('hr_admin_audit')->where($scope + ['action' => 'employee.manager_changed'])->countAllResults() === 1,
    'Confirmation replay cannot duplicate manager changes');
$html = $reviewMap([['B2', 'A1'], ['A1', ''], ['AB 001']]);
check(str_contains($html, 'Remove manager') && str_contains($html, 'Apply 3 changes')
    && str_contains($html, '2 employees will have their current managers removed'), 'Preview explicit and omitted blank cells as removals');
$applyMap();
check($managerOf('B2') === $staff['A1'] && ! $managerOf('A1') && ! $draftManager(), 'Apply removals before a reversed link');
$reviewMap([['A1', '003'], ['B2', '003']]);
$db->table('hr_employees')->where($scope + ['id' => $staff['B2']])->update(['manager_id' => null]);
$applyMap();
check(! $managerOf('A1') && ! $managerOf('B2'), 'Stale review rejects the entire batch');
$html = $reviewMap([['A1', ''], ['B2']]);
check(str_contains($html, 'All managers already match') && ! str_contains($html, '/manager-import/confirm'),
    'Already unassigned rows appear in the review without errors or duplicate writes');
echo "Passed assignment upload, scope, review, cycles, drafts, removals and stale batch checks.\n";

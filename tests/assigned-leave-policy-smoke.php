<?php

declare(strict_types=1);

use App\Modules\Leave\Controllers\LeavePolicyController;
use App\Modules\Leave\Services\AssignedLeavePolicy;
use App\Modules\Leave\Services\LeaveEligibility;
use App\Modules\Leave\Services\LeavePolicySettings;
use App\Modules\Leave\Services\OpeningLeave;

$policyId = $approvalInsert('hr_org_catalog', $scope + [
    'kind' => 'leave', 'name' => 'QA assigned benefits', 'permissions' => '[]',
]);
$configuration->createType($companyRow, $scope, $actor, 'QA policy annual', true);
$annualType = (int) $types->named($scope, 'QA policy annual')['id'];
$configuration->createType($companyRow, $scope, $actor, 'QA policy monthly', true);
$monthlyType = (int) $types->named($scope, 'QA policy monthly')['id'];
$policyStart = $renewalDate->modify('+2 years +4 months');
$policyDate = $policyStart->format('Y-m-d');
$policyYear = (int) $policyStart->format('Y');
$policyInput = ['effective_date' => $policyDate, 'revision' => '0', 'reason' => 'Synthetic leave policy check',
    'max_leave_days' => '3', 'floating_holiday_limit' => '4'];
foreach ($types->listForOrganization($scope, true) as $policyType) {
    $policyInput['types'][$policyType['id']] = array_fill_keys(array_keys(LeavePolicySettings::OPTIONS), 'inherit');
}
$policyInput['types'][$annualType] = ['access' => 'allow', 'accrual' => 'annual', 'accrual_days' => '10.5',
    'probation' => 'allow', 'carry' => 'capped', 'carry_days' => '2'];
$policyInput['types'][$monthlyType] = ['access' => 'allow', 'accrual' => 'monthly', 'accrual_days' => '1',
    'probation' => 'deny', 'carry' => 'expire'];
$policyInput['types'][$typeId]['access'] = 'deny';
$policyController = new LeavePolicyController();
$initWork($policyController);
$request->setGlobal('post', $policyInput);
$request->setHeader('X-HRM-Form', '1');
$policyResponse = $formFilter->after($request, $policyController->save($company, $policyId));
$request->removeHeader('X-HRM-Form');
$request->setGlobal('get', ['policy' => (string) $policyId, 'date' => $policyDate]);
$policyPage = $policyController->index($company)->getBody();
check(str_contains($policyPage, 'Annual grant · 10.5 days') && str_contains($policyPage, 'id="policy-editor"'),
    'Policy editor saves active leave type settings using the shared form flow');
$request->setGlobal('get', []);
$policyService = new LeavePolicySettings($db);
$policyService->save($companyRow, $scope, $actor, $policyId, $policyInput);
$expectInputFailure(fn () => $policyService->save($companyRow, $scope, $actor, $policyId,
    ['max_leave_days' => '9'] + $policyInput), 'Stale policy revision rejected');
$expectInputFailure(fn () => $policyService->save($companyRow, $scope, $actor, 99999999, $policyInput),
    'A policy outside this organization is rejected');
$policyPerson = (new App\Modules\Employees\Models\EmployeeModel($db))->requireInOrganization($scope, $employeeId)
    + ['timezone' => 'Asia/Kolkata'];
$assignPolicy = new App\Modules\Employees\Services\EmployeeSchedule($db);
$assignPolicy->add($admin, $actor, $policyPerson, $policyPerson['timezone'], $policyDate,
    ['leave' => ['id' => $policyId, 'name' => 'QA assigned benefits']], 'Synthetic dated policy assignment');
$resolver = new AssignedLeavePolicy($db);
check($resolver->resolve($policyPerson, $policyStart->modify('-1 day')->format('Y-m-d')) === null
    && $resolver->resolve($controlEmployee, $policyDate) === null, 'No early assignment or cross-employee policy leakage');
$eligible = new LeaveEligibility($db);
$probationary = ['onboarding_profile' => json_encode(['start_date' => $policyDate,
    'probation_review_date' => $policyStart->modify('+90 days')->format('Y-m-d')])] + $policyPerson;
$eligible->requireAllowed($probationary, $annualType, 2, $policyStart);
$expectInputFailure(fn () => $eligible->requireAllowed($probationary, $monthlyType, 2, $policyStart),
    'A probation exclusion is enforced when submitting a request');
check(!in_array($monthlyType, array_column($eligible->types($probationary, $policyDate), 'id')),
    'The probation restriction is also reflected in self-service choices');
$eligible->requireAllowed($policyPerson, $annualType, 6, $policyStart);
$expectInputFailure(fn () => $eligible->requireAllowed($policyPerson, $annualType, 7, $policyStart), 'Policy maximum enforced');
$expectInputFailure(fn () => $eligible->requireAllowed($policyPerson, $typeId, 1, $policyStart), 'Excluded leave blocked');
check((new App\Modules\Leave\Services\FloatingHolidays($db))->quota($policyPerson, $policyDate) === 4, 'Policy floating limit');
$planned = (new OpeningLeave($db))->planned($policyPerson, ['units' => [$typeId => 9, $monthlyType => 6]], $policyDate, false);
check($planned['units'] === [$annualType => 21], 'Policy opening replaces defaults without stacking credits');
$accrual->runScheduled($scope, $employeeId, $policyStart);
$accrual->runScheduled($scope, $employeeId, $policyStart->modify('+1 month'));
check($balance($annualType, $policyYear) === 21 && $balance($monthlyType, $policyYear) === 2,
    'Midyear policy grants once and accrues completed months');
$closePolicy = $policyStart->setDate($policyYear + 1, 1, 1);
$accrual->runScheduled($scope, $employeeId, $closePolicy);
$accrual->runScheduled($scope, $employeeId, $closePolicy);
check($balance($annualType, $policyYear + 1) === 25 && $balance($annualType, $policyYear) === 0
    && $balance($monthlyType, $policyYear) === 0, 'Policy cap, expiry and renewal replay safely');
echo "Passed assigned leave policy eligibility, entitlements, accrual, carry, expiry and replay.\n";

<?php

declare(strict_types=1);

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Performance\Controllers\EmployeePerformanceController;
use App\Modules\Performance\Controllers\PerformanceDirectoryController;
use App\Modules\Performance\Models\PerformanceReviewModel;
use App\Modules\Performance\Services\AnnualPerformance;
use App\Modules\Performance\Services\PerformanceRating;

$assertDenied = static function (callable $operation, string $description): void {
    try {
        $operation();
    } catch (DomainException) {
        return;
    }
    check(false, $description);
};

foreach ([0 => 0, 9 => 0, 10 => 200, 24 => 200, 25 => 500, 29 => 500, 30 => 700, 34 => 700,
    35 => 1000, 39 => 1000, 40 => 1200, 44 => 1200, 45 => 1500, 50 => 1500] as $marks => $expected) {
    check(PerformanceRating::recommended($marks) === $expected, "Performance rating band is correct for $marks marks");
}
check(PerformanceRating::amounts(101, 5000)['increment_minor'] === 51, 'Performance increase rounds half-up in minor units');

$scope = $attendanceScope;
$performanceOrg = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($scope['company_id'], $scope['tenant_id']);
$performanceCurrency = $performanceOrg['currency'];
$rater = (int) $orgAdmin->id;
$reviewer = $alternate;
$otherReviewerEmail = 'performance-other-reviewer@example.test';
$admin->accept($admin->invite($rater, $company, null, 'org_admin', $otherReviewerEmail), null, bin2hex(random_bytes(16)));
$otherReviewer = (int) $users->findByCredentials(['email' => $otherReviewerEmail])->id;
$performanceEmail = 'performance-fixture@example.test';
check($users->save(new CodeIgniter\Shield\Entities\User([
    'email' => $performanceEmail, 'password' => bin2hex(random_bytes(16)), 'active' => 1,
])), 'A synthetic performance employee can be created');
$performanceAccount = $users->findByCredentials(['email' => $performanceEmail]);
$db->table('hr_employees')->insert($scope + [
    'user_id' => $performanceAccount->id, 'branch_id' => $allowed, 'name' => 'Performance fixture', 'active' => 1,
]);
$employeeId = (int) $db->insertID();
$db->table('hr_employee_numbers')->insert($scope + ['employee_id' => $employeeId, 'number' => 'PERF-QA-01']);
$person = (new EmployeeModel($db))->requireInOrganization($scope, $employeeId);
$now = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
$year = (int) $now->format('Y');
$effective = $now->modify('first day of next month')->format('Y-m');
$profileService = new EmployeePayrollProfiles($db);
$profileService->save($person, $rater, $performanceCurrency, [
    'salary_month' => $now->format('Y-m'), 'monthly_salary' => '10000', 'basic' => '6000', 'housing' => '2000', 'other' => '2000',
    'pf' => 'yes', 'esi' => 'no', 'pt' => 'no', 'reason' => 'Synthetic current salary',
]);
$service = new AnnualPerformance($db);
$reviews = new PerformanceReviewModel($db);
$form = array_fill_keys(array_keys(PerformanceRating::CRITERIA), '9') + [
    'review_year' => (string) $year, 'effective_month' => $effective, 'request_key' => bin2hex(random_bytes(16)),
    'rating_note' => 'Synthetic annual evaluation', 'assigned_reviewer_id' => (string) $reviewer,
];
$assertDenied(fn () => $service->submit($scope, $employeeId, $rater, array_replace($form, ['assigned_reviewer_id' => (string) $performanceAccount->id])),
    'The employee being rated cannot be assigned to their own review');
$assertDenied(fn () => $service->submit($scope, $employeeId, $rater, array_replace($form, ['discipline' => '11'])),
    'An invalid performance rating must be rejected');
$service->submit($scope, $employeeId, $rater, $form);
$service->submit($scope, $employeeId, $rater, $form);
$review = $reviews->latest($scope, $employeeId, $year);
$assertDenied(fn () => $service->submit($scope, $employeeId, $rater, array_replace($form, ['request_key' => bin2hex(random_bytes(16))])),
    'A second pending review is rejected for the same employee and year');
check(count($reviews->history($scope, $employeeId)) === 1 && (int) $review['recommended_bps'] === 1500
    && (int) $review['revised_minor'] === 1150000 && (int) $review['assigned_reviewer_id'] === $reviewer,
    'The rating saves one exact proposal with its assigned reviewer and handles a replay');

$page = new EmployeePerformanceController();
$switchCaseActor($orgAdmin);
$initWork($page);
$raterPage = $page->index($company, $employeeId)->getBody();
check(str_contains($raterPage, 'Latest rating · ') && str_contains($raterPage, '<strong>90%</strong>')
    && substr_count($raterPage, '<progress aria-label=') >= 5 && str_contains($raterPage, 'Review status'),
    'The employee scorecard renders the latest percentage and criterion breakdown above history');
check(str_contains($raterPage, '45 / 50') && ! str_contains($raterPage, 'performance-decision-' . $review['id']),
    'The preparer can see their proposal but has no approval dialog');
$switchCaseActor($users->findById($reviewer));
$initWork($page);
$reviewerPage = $page->index($company, $employeeId)->getBody();
check(str_contains($reviewerPage, 'data-performance-suggest')
    && preg_match('/name="basic"[^>]+data-base-component="600000"/', $reviewerPage) === 1
    && preg_match('/name="housing"[^>]+data-base-component="200000"/', $reviewerPage) === 1
    && preg_match('/name="other"[^>]+data-base-component="200000"/', $reviewerPage) === 1
    && ! str_contains($raterPage, 'data-base-component'),
    'Only the eligible reviewer receives the proposal’s saved component split for suggestions');
$switchCaseActor($orgAdmin);
$initWork($page);
check(str_contains($raterPage, 'Approval by') && str_contains($raterPage, '<option value="' . $rater . '">')
    && str_contains($raterPage, '<option value="' . $reviewer . '" selected>'),
    'The approval picker enables an eligible submitter and preselects the assigned reviewer when editing');
check(str_contains($raterPage, 'Edit rating') && str_contains($raterPage, 'Edit yearly rating')
    && preg_match_all('/<select name="[a-z]+" data-performance-mark required>/', $raterPage) === 10
    && substr_count($raterPage, '<option value="0">0 / 10</option>') === 10
    && substr_count($raterPage, '<option value="10">10 / 10</option>') === 10,
    'The add and edit forms both use required dropdowns with zero through ten as choices');

$decision = ['decision' => 'approve', 'decision_note' => 'Synthetic approved override', 'final_percentage' => '12.50',
    'basic' => '6750', 'housing' => '2250', 'other' => '2250', 'review_version' => $review['request_key']];
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $review['id'], $rater, $decision),
    'A preparer cannot approve a rating assigned to a different account');
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $review['id'], $otherReviewer, $decision),
    'An otherwise authorized account cannot decide a review assigned to another reviewer');
$edit = array_replace($form, [
    'previous_id' => (string) $review['id'], 'request_key' => bin2hex(random_bytes(16)), 'discipline' => '8',
    'rating_note' => 'Corrected synthetic discipline mark', 'review_version' => $review['request_key'],
]);
$assertDenied(fn () => $service->submit($scope, $employeeId, $reviewer, $edit), 'A different submitter cannot edit a pending rating');
$service->submit($scope, $employeeId, $rater, $edit);
$service->submit($scope, $employeeId, $rater, $edit);
$previous = $review;
$review = $reviews->latest($scope, $employeeId, $year);
$history = $reviews->history($scope, $employeeId);
check(count($history) === 1 && (int) $review['id'] === (int) $previous['id'] && (int) $review['total_marks'] === 44
    && $review['state'] === 'pending' && $review['request_key'] !== $previous['request_key']
    && $db->table('hr_admin_audit')->where($scope + ['subject_id' => $review['id'], 'action' => 'performance_review.edited'])->countAllResults() === 1,
    'Editing updates the same pending rating and records one audit event even after a replay');
$assertDenied(fn () => $service->submit($scope, $employeeId, $rater, array_replace($edit, ['request_key' => bin2hex(random_bytes(16))])),
    'A stale edit form cannot overwrite the current rating');
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $previous['id'], $reviewer, $decision),
    'A reviewer cannot approve the rating from a form opened before the edit');
$decision['review_version'] = $review['request_key'];
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $review['id'], $reviewer, array_replace($decision, ['basic' => '0'])),
    'An incorrect revised salary split cannot be approved');
$service->decide($scope, $employeeId, (int) $review['id'], $reviewer, ['decision' => 'return', 'decision_note' => 'Confirm the component amounts.',
    'review_version' => $review['request_key']]);
check(substr_count($page->index($company, $employeeId)->getBody(), '<option value="9" selected>9 / 10</option>') === 4,
    'A returned rating preselects the previously saved marks in its revision form');
$nextForm = array_replace($form, ['previous_id' => (string) $review['id'], 'request_key' => bin2hex(random_bytes(16))]);
$service->submit($scope, $employeeId, $rater, $nextForm);
$revision = $reviews->latest($scope, $employeeId, $year);
$decision['review_version'] = $revision['request_key'];
$service->decide($scope, $employeeId, (int) $revision['id'], $reviewer, $decision);
$approved = $reviews->latest($scope, $employeeId, $year);
$salaries = new EmployeeSalaryModel($db);
$salary = $salaries->findForMonth($scope + ['employee_id' => $employeeId], $effective . '-01');
$structure = (new EmployeePayrollProfileModel($db))->forSalary($person, (int) $salary['id']);
check($approved['state'] === 'approved' && (int) $approved['final_bps'] === 1250 && (int) $approved['increment_minor'] === 125000
    && (int) $salary['monthly_minor'] === 1125000 && (int) $approved['salary_id'] === (int) $salary['id']
    && json_decode($structure['components'], true)['basic'] === 675000
    && count($reviews->history($scope, $employeeId)) === 2, 'Approval preserves the returned review and creates the effective salary and confirmed component version');
$assertDenied(fn () => $service->submit($scope, $employeeId, $rater, array_replace($edit, [
    'previous_id' => (string) $approved['id'], 'request_key' => bin2hex(random_bytes(16)),
])), 'An approved rating cannot be edited');
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $approved['id'], $reviewer, $decision),
    'A replayed approval cannot create a second salary version');

$zeroForm = array_replace($form, array_fill_keys(array_keys(PerformanceRating::CRITERIA), '0'), [
    'review_year' => (string) ($year - 1), 'request_key' => bin2hex(random_bytes(16)), 'assigned_reviewer_id' => '',
]);
$service->submit($scope, $employeeId, $rater, $zeroForm);
$zeroReview = $reviews->latest($scope, $employeeId, $year - 1);
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $zeroReview['id'], $rater, [
    'decision' => 'approve', 'decision_note' => 'Synthetic shared queue self approval', 'review_version' => $zeroReview['request_key'],
]), 'The submitter cannot approve their submission from the shared queue');
$service->decide($scope, $employeeId, (int) $zeroReview['id'], $otherReviewer, ['decision' => 'approve', 'decision_note' => 'Confirmed no increase.',
    'review_version' => $zeroReview['request_key']]);
$zeroReview = $reviews->latest($scope, $employeeId, $year - 1);
check($zeroReview['state'] === 'approved' && (int) $zeroReview['final_bps'] === 0 && $zeroReview['salary_id'] === null
    && count($salaries->historyForEmployee($person)) === 2, 'A zero increment records approval without creating a salary version');

$selfForm = array_replace($zeroForm, [
    'review_year' => (string) ($year - 3), 'request_key' => bin2hex(random_bytes(16)), 'assigned_reviewer_id' => (string) $rater,
]);
$service->submit($scope, $employeeId, $rater, $selfForm);
$selfReview = $reviews->latest($scope, $employeeId, $year - 3);
check(str_contains($page->index($company, $employeeId)->getBody(), 'performance-decision-' . $selfReview['id']),
    'The submitter sees the approval dialog when explicitly assigned to their own submission');
$service->decide($scope, $employeeId, (int) $selfReview['id'], $rater, [
    'decision' => 'approve', 'decision_note' => 'Synthetic designated self approval', 'review_version' => $selfReview['request_key'],
]);
$selfReview = $reviews->latest($scope, $employeeId, $year - 3);
$selfAudit = $db->table('hr_admin_audit')->where($scope + ['subject_id' => $selfReview['id'], 'action' => 'performance_review.approved'])->get()->getRowArray();
check($selfReview['state'] === 'approved' && (int) $selfReview['decided_by'] === $rater
    && json_decode($selfAudit['after_json'], true)['self_approved'] === true,
    'An eligible submitter can explicitly assign and approve their submission, and the decision is audited');

$staleForm = array_replace($form, [
    'review_year' => (string) ($year - 2), 'request_key' => bin2hex(random_bytes(16)),
    'effective_month' => $now->modify('first day of +3 months')->format('Y-m'),
]);
$service->submit($scope, $employeeId, $rater, $staleForm);
$staleReview = $reviews->latest($scope, $employeeId, $year - 2);
(new App\Modules\Employees\Services\EmployeeSalary($db))->record($admin, $reviewer, $person + ['employee_id' => $employeeId], $performanceCurrency, [
    'salary_month' => $now->modify('first day of +2 months')->format('Y-m'), 'monthly_salary' => '12000',
]);
$assertDenied(fn () => $service->decide($scope, $employeeId, (int) $staleReview['id'], $reviewer, array_replace($decision, [
    'review_version' => $staleReview['request_key'],
])),
    'A changed base salary cannot be approved through a stale proposal');
check($reviews->latest($scope, $employeeId, $year - 2)['state'] === 'pending', 'A rejected stale decision preserves the proposal');

$request->setGlobal('get', ['year' => (string) $year, 'status' => 'Approved']);
$directory = new PerformanceDirectoryController();
$initWork($directory);
check(str_contains($directory->index($company)->getBody(), 'Performance fixture')
    && $page->index($other, $employeeId)->getStatusCode() === 403, 'The annual queue displays only company-scoped ratings');
$request->setGlobal('get', ['year' => (string) $year, 'status' => 'Approved', 'employee_number' => 'QA-01']);
$numberResults = html_entity_decode($directory->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(preg_match_all('/<small class="record-name-subtitle">PERF-QA-01 · [^<]+<\/small>/', $numberResults) === 2,
    'The annual queue groups the employee number and branch under the name in List and Cards after a partial match');
check(preg_match('/name="employee_number"[^>]+value="QA-01"/', $numberResults) === 1, 'The number filter retains the selected value');
check($directory->index($other)->getStatusCode() === 403, 'A performance number filter cannot access another company');
$initWork($directory);
$request->setGlobal('get', ['year' => (string) $year, 'status' => 'Approved', 'employee_number' => 'PERF-MISSING']);
check(str_contains($directory->index($company)->getBody(), 'No performance reviews match these filters.'),
    'An unmatched employee number returns no performance reviews');
$request->setGlobal('get', ['employee' => (string) $employeeId]);
$startRating = $directory->index($company)->getBody();
check(str_contains($startRating, 'Add yearly rating') && str_contains($startRating, '/performance/employee#performance-new')
    && str_contains($startRating, 'data-performance-employee-picker') && str_contains($startRating, 'data-employee-search')
    && str_contains($startRating, 'Performance fixture · PERF-QA-01 · ')
    && str_ends_with($directory->employee($company)->getHeaderLine('Location'), '/performance#performance-new'),
    'The directory directly opens the rating editor for the selected employee');
$request->setGlobal('get', ['year' => (string) ($year - 2), 'status' => 'Awaiting approval']);
$decisionLink = '#performance-decision-' . $staleReview['id'];
$initWork($directory);
$pendingDirectory = html_entity_decode($directory->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(! str_contains($pendingDirectory, $decisionLink), 'The rater has no approval shortcut for their own proposal');
check(preg_match('/data-column="Review status">\s*<span[^>]+>Awaiting approval<\/span>\s*<small class="record-name-subtitle">Approval by [^<]+<\/small>/', $pendingDirectory) === 1,
    'The annual queue groups the pending reviewer beneath the status');
$switchCaseActor($users->findById($reviewer));
$initWork($directory);
check(str_contains(html_entity_decode($directory->index($company)->getBody()), $decisionLink), 'An independent reviewer can open the pending decision directly');
$initWork($page);
check(str_contains($page->index($company, $employeeId)->getBody(), '<option value="reject">Reject increment</option>'),
    'The assigned reviewer sees a rejection option');
$rejection = [
    'decision' => 'reject', 'decision_note' => 'The proposed increment is declined.', 'review_version' => $staleReview['request_key'],
];
$rejectReview = fn (int $actor, array $input) => $service->decide($scope, $employeeId, (int) $staleReview['id'], $actor, $input);
$assertDenied(fn () => $rejectReview($otherReviewer, $rejection), 'A different reviewer cannot reject the assigned review');
$assertDenied(fn () => $rejectReview($reviewer, array_replace($rejection, ['decision_note' => ''])), 'Rejection requires a reason');
$assertDenied(fn () => $rejectReview($reviewer, array_replace($rejection, ['review_version' => 'stale'])), 'Rejection requires the current version');
$salaryBeforeRejection = $salaries->historyForEmployee($person);
$rejectReview($reviewer, $rejection);
$assertDenied(fn () => $rejectReview($reviewer, $rejection), 'Rejection cannot be replayed');
$rejected = $reviews->latest($scope, $employeeId, $year - 2);
$assertDenied(fn () => $service->submit($scope, $employeeId, $rater, array_replace($staleForm, [
    'previous_id' => (string) $rejected['id'], 'request_key' => bin2hex(random_bytes(16)),
])), 'A rejected review cannot be revised');
$request->setGlobal('get', ['year' => (string) ($year - 2), 'status' => 'Rejected']);
check($rejected['state'] === 'rejected' && $rejected['decision_note'] === $rejection['decision_note']
    && $rejected['salary_id'] === null && $salaries->historyForEmployee($person) === $salaryBeforeRejection
    && $db->table('hr_admin_audit')->where($scope + ['subject_id' => $rejected['id'], 'action' => 'performance_review.rejected'])->countAllResults() === 1
    && str_contains($directory->index($company)->getBody(), 'Performance fixture')
    && str_contains($page->index($company, $employeeId)->getBody(), $rejection['decision_note']),
    'Rejection closes the review, preserves the reason and audit, appears in the rejected queue, and leaves salary history intact');
$changeGranularRole(['employee_view', 'performance_view']);
$initWork($directory);
check(str_contains($directory->index($company)->getBody(), 'Submit ratings to add a rating')
    && $directory->employee($company)->getStatusCode() === 403, 'Read-only access explains the missing action and refuses the start endpoint');
$changeGranularRole(['employee_view', 'performance_create']);
$initWork($page);
$ratingOnly = $page->index($company, $employeeId)->getBody();
check(str_contains($ratingOnly, 'performance-scorecard') && ! str_contains($ratingOnly, 'performance-pay-value'),
    'Employee scorecards keep pay history private for rating-only users');
check(str_contains($ratingOnly, 'Performance fixture') && ! str_contains($ratingOnly, 'data-performance-salaries=')
    && ! str_contains($ratingOnly, 'name="override_percentage"') && ! str_contains($ratingOnly, '11,250'),
    'A delegated rater without Payroll Inputs cannot read salaries or override the percentage');
$changeGranularRole(['employee_view', 'performance_create', 'performance_approve']);
$initWork($page);
$withoutPayroll = (int) auth()->id();
check(str_contains($page->index($company, $employeeId)->getBody(), '<option value="' . $withoutPayroll . '" disabled>'),
    'Performance approval without Payroll Inputs leaves the submitter option disabled');
$assertDenied(fn () => $service->submit($scope, $employeeId, $withoutPayroll, array_replace($zeroForm, [
    'review_year' => (string) ($year - 4), 'request_key' => bin2hex(random_bytes(16)), 'assigned_reviewer_id' => (string) $withoutPayroll,
])), 'The server rejects self-assignment without Payroll Inputs even if the account has performance approval');
$switchCaseActor($performanceAccount);
$initWork($page);
check($page->index($company, $employeeId)->getStatusCode() === 403, 'Employee self-service cannot access the restricted review route');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
echo "Passed annual rating bands, role scope, returned history, final rejection, approval, exact minor units and effective salary versions.\n";

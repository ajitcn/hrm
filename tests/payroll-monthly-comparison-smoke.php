<?php

declare(strict_types=1);

// Synthetic snapshots are scoped by the surrounding final payroll fixture transaction.
$comparisonPerson = static fn (string $name, string $number, string $branch, int $gross, int $deductions, int $statutory): array => [
    'name' => $name, 'number' => $number, 'branch' => $branch,
    'money' => ['gross' => $gross, 'deductions' => $deductions, 'statutory' => $statutory, 'net' => $gross - $deductions - $statutory],
];
$comparisonRun = static function (string $month, string $state, array $people, string $currency = 'INR') use ($attendanceScope, $freshFinal, $snapshots, $finalModel, $reviewer): int {
    $totals = ['gross' => 0, 'deductions' => 0, 'statutory' => 0, 'net' => 0];
    foreach ($people as $person) {
        foreach ($person['money'] as $key => $amount) {
            $totals[$key] += $amount;
        }
    }
    $snapshot = array_replace($freshFinal, ['month' => $month, 'people' => $people, 'totals' => $totals, 'currency' => $currency]);
    return (int) $finalModel->insert($attendanceScope + [
        'month_start' => $month, 'draft_id' => $snapshot['draftId'], 'calculation_id' => $snapshot['calculationId'],
        'state' => $state, 'active_slot' => in_array($state, ['pending', 'locked'], true) ? 1 : null,
        'source_hash' => $snapshots->fingerprint($snapshot), 'snapshot' => $snapshots->encode($snapshot),
        'request_key' => bin2hex(random_bytes(16)), 'prepared_by' => $reviewer,
        'prepared_at' => '2004-02-12T10:00:00Z', 'prepare_reason' => 'Synthetic comparison',
    ]);
};
$steadyPeople = [];
for ($position = 1; $position <= 26; $position++) {
    $steadyPeople[990000 + $position] = $comparisonPerson("Steady Employee $position", "S$position", 'Central branch', 50000, 1000, 0);
}
$priorPeople = [
    910001 => $comparisonPerson('Old employee name', '0051', 'Old home branch', 100000, 1000, 2000),
    910002 => $comparisonPerson('Leaving Employee', '0052', 'Central branch', 50000, 1000, 2000),
] + $steadyPeople;
$currentPeople = [
    910001 => $comparisonPerson('Renamed Employee', '0151', 'New home branch', 115000, 3000, 2500),
    910003 => $comparisonPerson('Joining Employee', '0053', 'Central branch', 80000, 2000, 2000),
] + $steadyPeople;
$priorRunForComparison = $comparisonRun('2003-12-01', 'locked', $priorPeople);
$currentRunForComparison = $comparisonRun('2004-01-01', 'pending', $currentPeople);
$missingComparison = $comparisonRun('2004-03-01', 'pending', $currentPeople);
$retiredComparison = $comparisonRun('2004-02-01', 'returned', $currentPeople);
$comparisonRun('2004-02-01', 'pending', $priorPeople);
$comparisonRun('2004-05-01', 'locked', $priorPeople, 'BDT');
$currencyComparison = $comparisonRun('2004-06-01', 'pending', $currentPeople);

$monthlyComparison = new App\Modules\Payroll\Services\PayrollMonthlyComparison($db);
$monthlyData = $monthlyComparison->forRun($attendanceScope, $currentRunForComparison);
foreach ([10 => 1, 20 => 0] as $variance => $expected) {
    $varianceView = (new App\Modules\Payroll\Services\PayrollMonthlyComparisonPresenter())->page(
        $monthlyData, $finalPath, ['variance' => (string) $variance, 'status' => 'increase']);
    check(count($varianceView['collection']['rows']) === $expected, 'Net change filters exclude joiners and apply the reviewer threshold');
}
check($monthlyData['previous']['id'] === $priorRunForComparison && $monthlyData['previousMonth'] === '2003-12-01'
    && $monthlyData['current']['state'] === 'pending', 'January compares against the immediately preceding December lock');
check($monthlyData['people'][910001]['status'] === 'changed'
    && $monthlyData['people'][910001]['amounts']['gross']['delta'] === 15000
    && $monthlyData['people'][910001]['amounts']['deductions']['delta'] === 2500
    && $monthlyData['people'][910001]['amounts']['net']['delta'] === 12500
    && $monthlyData['people'][910001]['previousBranch'] === 'Old home branch',
    'Stable employee identity and minor-unit arithmetic detect pay changes after a rename and branch transfer');
check($monthlyData['people'][910002]['status'] === 'leaver' && $monthlyData['people'][910002]['amounts']['net']['delta'] === -47000
    && $monthlyData['people'][910003]['status'] === 'joiner' && $monthlyData['people'][910003]['amounts']['net']['previous'] === null
    && $monthlyData['totals']['gross']['delta'] === 45000 && $monthlyData['totals']['deductions']['delta'] === 3500
    && $monthlyData['totals']['net']['delta'] === 41500, 'Payroll joiners and leavers reconcile to the company change');
check($monthlyComparison->forRun($attendanceScope, $missingComparison)['blocked'] === 'missing'
    && $monthlyComparison->forRun($attendanceScope, $currencyComparison)['blocked'] === 'currency'
    && $monthlyComparison->forRun($attendanceScope, $retiredComparison) === null
    && $monthlyComparison->forRun($otherScope, $currentRunForComparison) === null, 'Pending baselines, currency mismatches, retired runs and foreign scope never yield figures');

$monthlyPage = new App\Modules\Payroll\Controllers\PayrollMonthlyComparisonController();
$request->setGlobal('get', []);
$initWork($monthlyPage);
$monthlyHtml = $monthlyPage->index($company, $currentRunForComparison)->getBody();
check(str_contains($monthlyHtml, 'Month-over-month payroll comparison') && str_contains($monthlyHtml, 'Awaiting approval')
    && str_contains($monthlyHtml, 'Payroll joiner') && str_contains($monthlyHtml, 'Payroll leaver')
    && str_contains($monthlyHtml, 'New home branch') && str_contains($monthlyHtml, '+INR 415.00')
    && ! str_contains($monthlyHtml, 'Steady Employee')
    && str_contains($monthlyHtml, '<details class="filter-panel">'), 'The comparison defaults to changed rows with closed shared filters');
$request->setGlobal('get', ['q' => '0051', 'status' => 'deductions']);
$filteredMonthlyHtml = $monthlyPage->index($company, $currentRunForComparison)->getBody();
check(str_contains($filteredMonthlyHtml, 'Renamed Employee') && ! str_contains($filteredMonthlyHtml, 'Joining Employee'),
    'Bookmarkable filters can match an old employee number and an exact change type');
$request->setGlobal('get', ['status' => 'unchanged', 'page' => '2']);
$secondMonthlyHtml = html_entity_decode($monthlyPage->index($company, $currentRunForComparison)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($secondMonthlyHtml, 'Steady Employee 26') && ! str_contains($secondMonthlyHtml, 'Steady Employee 25')
    && str_contains($secondMonthlyHtml, 'status=unchanged'), 'Payroll comparison pagination preserves change filters');
$request->setGlobal('get', []);
check(str_contains($monthlyPage->index($company, $missingComparison)->getBody(), 'No locked payroll run is available for February 2004.')
    && ! str_contains($monthlyPage->index($company, $currencyComparison)->getBody(), '+INR')
    && $monthlyPage->index($company, $retiredComparison)->getStatusCode() === 404, 'Unavailable comparisons give explicit feedback without showing calculated differences');
$initWork($finalController);
$comparedRegister = html_entity_decode($finalController->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$comparedDetail = html_entity_decode($finalController->detail($company, $id)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($comparedRegister, "/final/$currentRunForComparison/compare") && str_contains($comparedDetail, "/final/$id/compare"),
    'The comparison is linked from pending runs and locked run details');

$switchCaseActor($taskManager);
$initWork($monthlyPage);
check($monthlyPage->index($company, $currentRunForComparison)->getStatusCode() === 403, 'Branch managers cannot open company-wide payroll comparisons');
$switchCaseActor($orgAdmin);
$initWork($monthlyPage);
check($monthlyPage->index($other, $currentRunForComparison)->getStatusCode() === 403, 'The comparison uses the final payroll organization authorization');
$originalComparison = $finalModel->record($attendanceScope, $currentRunForComparison);
$finalModel->change($attendanceScope, $currentRunForComparison, ['state' => 'pending'], ['state' => 'locked']);
check($monthlyComparison->forRun($attendanceScope, $currentRunForComparison)['current']['state'] === 'locked'
    && $finalModel->record($attendanceScope, $currentRunForComparison)['snapshot'] === $originalComparison['snapshot'],
    'A locked current run uses the same saved figures without rewriting the snapshot');
$finalModel->change($attendanceScope, $priorRunForComparison, ['state' => 'locked'], ['snapshot' => '{}']);
check($monthlyPage->index($company, $currentRunForComparison)->getStatusCode() === 409, 'A damaged previous snapshot blocks all comparisons');
echo "Passed month-over-month payroll comparison, exact amounts, scope, source integrity and historical month boundaries.\n";

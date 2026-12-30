<?php

use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use App\Modules\Payroll\Services\PayrollApplicability;
use App\Modules\Payroll\Services\PayrollDraftRuns;
use App\Modules\Payroll\Services\PayrollStatutoryAmounts;
use App\Modules\Payroll\Services\PayrollStatutoryReconciliationPresenter;

(function () use ($db, $bulkActor, $completionEmployee, $profiles, $payrollMonth, $request): void {
    $scope = array_intersect_key($completionEmployee, array_flip(['company_id', 'tenant_id']));
    $service = new PayrollApplicability($db);
    $settings = new PayrollApplicabilityModel($db);
    $reader = new PayrollPreparationModel($db);
    $id = $completionEmployee['id'];
    $month = $payrollMonth . '-01';
    $next = (new DateTimeImmutable($month))->modify('+1 month')->format('Y-m');
    $get = static fn ($date) => $reader->salaries($scope, null, $date)[$id];
    $before = $get($month);
    $input = ['revision' => '0', 'reason' => 'Synthetic decision', 'pf' => 'yes', 'esi' => 'no', 'pt' => 'no'];
    $statutory = new App\Modules\Payroll\Controllers\PayrollStatutoryController();
    $statutory->initController($request, service('response', null, false), service('logger'));
    $submit = static function (array $fields, callable $action) use ($request): void {
        $post = $request->getPost();
        $method = $request->getMethod();
        $request->setGlobal('post', $fields);
        $request->setMethod('POST')->setHeader('X-HRM-Form', '1');
        try {
            $reply = (new App\Filters\AjaxFormResponse())->after($request, $action());
            check($reply->getStatusCode() === 200 && $reply->hasHeader('X-HRM-CSRF')
                && isset(json_decode($reply->getBody(), true)['location']), 'Shared AJAX returns a redirect and CSRF token');
        } finally {
            $request->removeHeader('X-HRM-Form')->setMethod($method);
            $request->setGlobal('post', $post);
        }
    };
    $submit(['effective_month' => $payrollMonth] + $input, fn () => $statutory->defaults((int) $scope['company_id']));
    check(PayrollApplicability::values($settings->latest($scope))['esi'] === 'no' && $get($month) === $before,
        'Defaults do not rewrite salary profiles');
    $controller = new App\Modules\Payroll\Controllers\EmployeePayrollController();
    $controller->initController($request, service('response', null, false), service('logger'));
    $page = $controller->index((int) $scope['company_id'], (int) $id)->getBody();
    $form = explode('id="salary-structure"', $page)[1] ?? '';
    foreach (['pf', 'esi', 'pt'] as $key) {
        $select = explode('</select>', explode('name="' . $key . '"', $form)[1] ?? '')[0];
        check(str_contains($select, 'value="' . $input[$key] . '" selected'), "Salary editor prefills $key");
    }
    $adminPage = html_entity_decode($statutory->index((int) $scope['company_id'])->getBody(), ENT_QUOTES | ENT_HTML5);
    check(str_contains($adminPage, 'id="statutory-defaults"')
        && str_contains(explode('aria-label="Filter statutory policy versions"', $adminPage)[0],
            'href="#statutory-defaults" data-editor-trigger')
        && str_contains($adminPage, 'Monthly PT amount not set'),
        'Authorized admins see the defaults action above policy filters and can open the editor');
    $change = $input + ['effective_month' => $next, 'profile_id' => (string) $profiles[0]['id']];
    foreach ([[$bulkActor, ['pf' => 'invalid']], [$bulkActor, ['profile_id' => '0']],
        [(int) $completionEmployee['user_id'], []]] as [$actor, $patch]) {
        try {
            $service->save($scope, $actor, $patch + $change, $completionEmployee);
            throw new LogicException('Invalid statutory setting accepted');
        } catch (DomainException) {
        }
    }
    $warning = static function (string $period) use ($reader, $scope, $id): bool {
        $rows = (new App\Modules\Payroll\Services\PayrollPreparation($reader))
            ->employees($scope, null, new DateTimeImmutable($period . '-01'), 'INR');
        foreach ($rows as $row) {
            if (! $row['isDraft'] && (int) $row['id'] === (int) $id) {
                return in_array('Statutory settings need review', $row['flags'], true);
            }
        }
        throw new LogicException('Employee missing from payroll preparation');
    };
    check($warning($next), 'Incomplete employee coverage triggers a warning despite saved organization defaults');
    $submit($change, fn () => $controller->statutory((int) $scope['company_id'], (int) $id));
    check(! $warning($next) && $warning($payrollMonth), 'The warning clears only from the selected month');
    check($db->table('hr_admin_audit')->where($scope + ['actor_id' => $bulkActor, 'subject_id' => $id,
        'action' => 'payroll.applicability_changed'])->countAllResults() === 1, 'Employee coverage is audited');
    $after = $get($next . '-01');
    check($get($month) === $before && PayrollApplicability::values($after)['esi'] === 'no'
        && $after['salary_id'] === $before['salary_id'] && $after['profile_id'] === $before['profile_id']
        && $after['monthly_minor'] === $before['monthly_minor'], 'Only coverage changes from the effective month');
    try {
        $service->save($scope, $bulkActor, ['pf' => 'no'] + $change, $completionEmployee);
        throw new LogicException('Stale settings replayed');
    } catch (DomainException) {
    }
    $service->save($scope, $bulkActor, ['revision' => '1', 'pf' => '', 'pt' => '', 'esi' => ''] + $input);
    $update = fn ($fields) => $submit($fields + $change, fn () => $controller->statutory((int) $scope['company_id'], (int) $id));
    $update(['revision' => '1', 'pt' => 'yes', 'pt_amount' => '200.00']);
    $saved = PayrollApplicability::values($get($next . '-01'));
    check(($saved['pt_minor'] ?? null) === 20000 && $saved['pt_branch'] === (int) $completionEmployee['branch_id']
        && $get($month) === $before, 'Monthly PT is employee, branch and month specific');
    $query = $request->getGet();
    $request->setGlobal('get', ['month' => $next]);
    $page = $controller->index((int) $scope['company_id'], (int) $id)->getBody();
    $request->setGlobal('get', $query);
    check(str_contains($page, 'Edit PT amount') && str_contains($page, 'value="200.00"'), 'Employee PT amount is editable');
    $preview = static fn () => (new PayrollDraftRuns($db))->preview($scope,
        ['currency' => 'INR', 'country' => 'IN', 'timezone' => 'Asia/Kolkata'], new DateTimeImmutable($next . '-01'));
    $draft = $preview();
    $branch = $saved['pt_branch'];
    $calculation = [
        'month' => $draft['month'], 'rows' => $draft['people'],
        'statutory' => ["pt:$branch" => ['id' => 1, 'coverage' => 'configured']],
    ];
    $resolver = new PayrollStatutoryAmounts();
    $reconcile = static function (array $snapshot) use ($resolver, $calculation, $id): array {
        $pt = $resolver->requirements($snapshot, $calculation, (int) $id)['pt'];
        $lines = $resolver->amounts(['pt' => $pt], [], 100000);
        return $resolver->totals(['amounts' => json_encode($lines, JSON_THROW_ON_ERROR)], 100000);
    };
    check($reconcile($draft) === ['employee' => 20000, 'employer' => 0, 'balance' => 80000],
        'Saved PT flows through payroll preview and reduces pay exactly once under a manual policy');
    foreach ([['yes', '-1'], ['yes', '1.001'], ['no', '200']] as [$coverage, $amount]) {
        try {
            $service->save($scope, $bulkActor, ['revision' => '2', 'pt' => $coverage, 'pt_amount' => $amount] + $change, $completionEmployee);
            throw new LogicException('Invalid employee PT accepted');
        } catch (DomainException) {
        }
    }
    $update(['revision' => '2', 'pt' => 'yes', 'pt_amount' => '150.25']);
    check(PayrollApplicability::values($get($next . '-01'))['pt_minor'] === 15025, 'PT changes preserve paise');
    check($reconcile($preview())['balance'] === 84975 && $reconcile($draft)['balance'] === 80000,
        'An updated PT amount affects fresh previews only');
    $submit(['revision' => '2', 'effective_month' => $next, 'pt_amount' => '200', 'pt' => 'yes'] + $input,
        fn () => $statutory->defaults((int) $scope['company_id']));
    $request->setGlobal('get', ['month' => substr($month, 0, 7)]);
    $previous = $statutory->index((int) $scope['company_id'])->getBody();
    check(str_contains($previous, 'Newer defaults start') && ! str_contains($previous, 'Monthly PT · INR 200.00'),
        'The previous period flags scheduled defaults without applying them early');
    $request->setGlobal('get', ['month' => $next]);
    check(str_contains($statutory->index((int) $scope['company_id'])->getBody(), 'Monthly PT · INR 200.00'),
        'The statutory page displays the saved default amount for its effective month');
    $request->setGlobal('get', $query);
    check(! isset(PayrollApplicability::values($settings->defaultsForMonth($scope, $month))['pt_minor'])
        && $reconcile($preview())['balance'] === 84975, 'New default respects prior months and employee overrides');
    $update(['revision' => '3', 'pt' => 'yes', 'pt_amount' => '']);
    check($reconcile($preview())['balance'] === 80000, 'Clearing the override restores the organization amount');
    $listPt = static function (array $snapshot, array $entries = []) use ($calculation, $id): string {
        $key = "employee:$id";
        $calculation['rows'] = [$key => $snapshot['people'][$key] + [
            'state' => 'calculated', 'totals' => ['beforeStatutory' => 100000],
        ]];
        $screen = (new PayrollStatutoryReconciliationPresenter('payroll'))->workspace(
            ['source' => $snapshot, 'calculation' => $calculation], $entries, [], null,
        );
        return $screen['collection']['rows'][0]['cells'][2];
    };
    check($listPt($preview()) === 'INR 200.00 (suggested)', 'Organization PT is visible before submission');
    check($listPt($preview(), [$id => ['state' => 'approved', 'amounts' => '{"pt":{"employee":15025,"employer":0}}']])
        === 'INR 150.25', 'The reviewed amount supersedes the suggestion');
    $request->setGlobal('get', ['month' => $next]);
    $inherited = $controller->index((int) $scope['company_id'], (int) $id)->getBody();
    $request->setGlobal('get', $query);
    check(str_contains($inherited, 'Organization default') && str_contains($inherited, 'INR 200.00'),
        'The employee sees the inherited amount and its source');
    $update(['revision' => '4', 'pt' => 'yes', 'pt_amount' => '0']);
    check($reconcile($preview())['balance'] === 100000, 'Explicit zero overrides the organization amount');
    check($listPt($preview()) === 'INR 0.00 (suggested)', 'Zero PT is visible in reconciliation');
    $update(['revision' => '5', 'pt_amount' => '']);
    check(! isset($preview()['people']["employee:$id"]['salary']['profile']['ptMinor']), 'Excluded employees do not inherit PT');
    $service->save($scope, $bulkActor, ['revision' => '3', 'pf' => '', 'pt' => '', 'esi' => '', 'pt_amount' => ''] + $input);
    check(! isset(PayrollApplicability::values($get($next . '-01'))['pt_minor']), 'Removing PT clears the saved amount');
    $rules = [
        'pf' => ['basis' => 'basic', 'value' => '10'],
        'pf_employer' => ['basis' => 'fixed', 'value' => '100'],
        'esi' => ['basis' => 'gross', 'value' => '1.25'],
        'esi_employer' => ['basis' => 'gross', 'value' => '2.50'],
        'tds' => ['basis' => 'fixed', 'value' => '125'],
        'other' => ['basis' => 'fixed', 'value' => '50', 'name' => 'Synthetic canteen'],
    ];
    $defaultRules = ['revision' => '4', 'effective_month' => $next, 'deductions' => $rules,
        'pt_amount' => '1', 'pt_basis' => 'gross', 'pt' => 'yes'] + $input;
    $submit($defaultRules, fn () => $statutory->defaults((int) $scope['company_id']));
    $update(['revision' => '6', 'esi' => 'yes', 'pt' => 'yes', 'deductions' => [
        'tds' => ['basis' => 'fixed', 'value' => '150.25'],
    ]]);
    $captured = $preview();
    $person = $captured['people']["employee:$id"];
    $capturedRules = $person['salary']['profile']['deductions'];
    check($capturedRules['tds']['value'] === 15025 && $capturedRules['other']['name'] === 'Synthetic canteen'
        && $capturedRules['pf']['basis'] === 'basic' && $get($month) === $before, 'Dated per-scheme inheritance and overrides');
    $request->setGlobal('get', ['month' => $next]);
    $editorPage = html_entity_decode($controller->index((int) $scope['company_id'], (int) $id)->getBody(), ENT_QUOTES | ENT_HTML5);
    check(str_contains($editorPage, 'INR 3487.75') && str_contains($editorPage, 'INR 31512.25')
        && str_contains($editorPage, 'INR 437.50') && str_contains($editorPage, 'INR 350.00'),
        'Monthly estimate uses employee overrides, percentage PT and excludes employer shares');
    $request->setGlobal('get', $query);
    check(str_contains($editorPage, 'Salary Deductions') && str_contains($editorPage, '10.00% of earned basic')
        && str_contains($editorPage, 'INR 150.25') && str_contains($editorPage, '1.00% of gross')
        && str_contains($editorPage, 'name="deductions[tds][value]"'), 'Employee editor shows fixed, percentage and inherited amounts');
    $row = ['branchId' => $branch, 'totals' => ['gross' => 200001, 'beforeStatutory' => 200001],
        'lines' => [['kind' => 'fixed', 'label' => 'Basic pay', 'amount' => 100005]]];
    $calc = ['rows' => ["employee:$id" => $row], 'statutory' => array_fill_keys(
        ['pt:' . $branch, 'tds:company', 'pf:company', 'esi:company'], ['id' => 1, 'coverage' => 'configured'],
    )];
    $schemes = $resolver->requirements($captured, $calc, (int) $id);
    $calc['month'] = $next . '-01';
    $calc['rows']["employee:$id"] += ['state' => 'calculated', 'branch' => 'Test', 'name' => 'Example', 'number' => 'QA'];
    $review = (new PayrollStatutoryReconciliationPresenter('payroll'))->workspace(
        ['source' => $captured, 'calculation' => $calc], [], [], null,
    );
    check($review['collection']['rows'][0]['cells'][3] === 'INR 295.26 (estimated)' && $review['totals'] === [],
        'Calculated deductions are visible before approval and excluded from approved totals');
    $amounts = $resolver->amounts($schemes, [], 200001);
    check($amounts['pf']['employee'] === 10001 && $amounts['esi']['employee'] === 2500
        && $amounts['pt']['employee'] === 2000 && $amounts['tds']['employee'] === 15025
        && $resolver->totals(['amounts' => json_encode($amounts)], 200001)
            === ['employee' => 29526, 'employer' => 15000, 'balance' => 170475],
        'Monthly statutory amounts round once and exclude employer contributions from deductions');
    foreach ([['basis' => 'gross', 'value' => '100.01'], ['basis' => 'unknown', 'value' => '100'],
        ['basis' => 'fixed', 'value' => '-1']] as $invalid) {
        try {
            $service->save($scope, $bulkActor, ['revision' => '7', 'deductions' => ['tds' => $invalid]] + $change, $completionEmployee);
            throw new LogicException('Invalid deduction accepted');
        } catch (DomainException) {
        }
    }
    check(str_contains($editorPage, 'Edit salary structure') && str_contains($editorPage, 'value="35000.00"'),
        'The current structure opens with the saved monthly pay');
    $correction = [
        'correction_profile' => (string) $profiles[0]['id'], 'salary_revision' => '0',
        'salary_month' => $payrollMonth, 'display_month' => $next, 'monthly_salary' => '36000',
        'basic' => '26000', 'housing' => '5000', 'other' => '5000', 'annual_ctc' => '460000',
        'reason' => 'Synthetic correction',
    ];
    $corrector = new App\Modules\Payroll\Services\SalaryCorrections($db);
    $example = App\Modules\Payroll\Services\SalaryDeductionPresenter::summary(
        $get($next . '-01'), ['deductions' => $capturedRules], $branch, null, ['minor' => 0],
        [['id' => 10, 'currency' => 'INR', 'amount_minor' => 20000]], ['tds:company' => ['coverage' => 'not_applicable']],
    );
    check($example['total'] === 'INR 3187.50' && $example['net'] === 'INR 31812.50',
        'Estimate includes the approved installment once, honors zero PT and excludes disabled TDS');
    $submit($correction, fn () => $controller->save((int) $scope['company_id'], (int) $id));
    $snapshot = $db->table('hr_salary_corrections')->where($scope + ['employee_id' => $id])->get()->getRowArray();
    check($snapshot && json_decode($snapshot['changes'], true)['before']['monthly_minor'] === 3500000
        && (int) $get($month)['monthly_minor'] === 3600000 && $preview()['people']["employee:$id"]['salary']['profile']['deductions'] === $capturedRules,
        'Salary correction archives the original salary and preserves employee overrides');
    $request->setGlobal('get', ['month' => $next]);
    $editedPage = html_entity_decode($controller->index((int) $scope['company_id'], (int) $id)->getBody(), ENT_QUOTES | ENT_HTML5);
    $request->setGlobal('get', $query);
    $overview = explode('</section>', explode('class="salary-rule-summary salary-estimate"', $editedPage)[1] ?? '')[0];
    $overview = preg_replace('/\s+/', ' ', strip_tags(str_replace('><', '> <', $overview)));
    foreach (['EPF INR 2600.00', 'ESI INR 450.00', 'Monthly professional tax · INR 360.00',
        'TDS INR 150.25 Employee override', 'Synthetic canteen INR 50.00', 'Total deductions INR 3610.25',
        'Estimated take-home salary INR 32389.75'] as $expected) {
        check(str_contains($overview, $expected), 'Edited salary overview must show ' . $expected);
    }
    echo "Passed salary recalculation after AJAX edit: INR 3610.25 deducted, INR 32389.75 take-home.\n";
    foreach ([[$bulkActor, []], [$bulkActor, ['salary_revision' => '1', 'correction_profile' => '0']],
        [$bulkActor, ['salary_revision' => '1', 'basic' => '1']], [(int) $completionEmployee['user_id'], ['salary_revision' => '1']]] as [$actor, $extra]) {
        try {
            $corrector->save($completionEmployee, $actor, $extra + ['monthly_salary' => '37000', 'basic' => '27000'] + $correction);
            throw new LogicException('Invalid salary correction accepted');
        } catch (DomainException) {
        }
    }
    echo "Passed salary correction, archive, overrides, replay and access checks.\n";
    $clear = array_fill_keys(array_keys($rules), ['value' => '']);
    $update(['revision' => '7', 'deductions' => $clear]);
    $service->save($scope, $bulkActor, ['revision' => '5', 'pf' => '', 'pt' => '', 'esi' => '', 'pt_amount' => '', 'deductions' => $clear] + $input);
    check(! isset($preview()['people']["employee:$id"]['salary']['profile']['deductions']), 'Clearing defaults removes recurring rules');
    $employeeModel = new App\Modules\Employees\Models\EmployeeModel($db);
    $ownId = $employeeModel->idForAccount($scope, $bulkActor);
    if ($ownId === null) {
        $db->table('hr_employees')->insert($scope + [
            'branch_id' => $branch, 'user_id' => $bulkActor, 'name' => 'Synthetic payroll admin', 'active' => 1,
        ]);
        $ownId = (int) $db->insertID();
    }
    $ownSave = fn () => $controller->save((int) $scope['company_id'], $ownId);
    $submit(['salary_month' => $next, 'monthly_salary' => '30000', 'basic' => '20000',
        'housing' => '5000', 'other' => '5000', 'reason' => 'Synthetic admin structure'], $ownSave);
    $ownSalary = $reader->salaries($scope, null, $next . '-01')[$ownId];
    $submit(['correction_profile' => (string) $ownSalary['profile_id'], 'salary_month' => $next] + $correction, $ownSave);
    $audit = $db->table('hr_admin_audit')->where($scope + ['actor_id' => $bulkActor, 'subject_id' => $ownSalary['profile_id'],
        'action' => 'employee_payroll_profile.corrected'])->get()->getRowArray();
    check((int) $reader->salaries($scope, null, $next . '-01')[$ownId]['monthly_minor'] === 3600000
        && json_decode($audit['after_json'], true)['self_edit'] === true, 'Authorized salary self-edit must be audited');
    echo "Passed authorized own salary creation and correction through shared AJAX.\n";
    echo "Passed statutory defaults, effective months, scope, replay and salary preservation.\n";
})();

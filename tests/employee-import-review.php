<?php

declare(strict_types=1);

use App\Modules\Employees\Controllers\EmployeeImportController;
use App\Modules\Employees\Services\EmployeeWorkbook;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;

$scope = ['tenant_id' => $tenant, 'company_id' => $company];
$upload = new class(config('App'), $request->getUri(), null, $request->getUserAgent()) extends IncomingRequest {
    public string $workbookPath;
    public string $filename = 'directory.xlsx';
    public function getFile(string $fileID): UploadedFile
    {
        return new class($this->workbookPath, $this->filename) extends UploadedFile {
            public function isValid(): bool
            {
                return true;
            }
        };
    }
};
$upload->workbookPath = tempnam(WRITEPATH . 'cache', 'directory-');
$controller = new EmployeeImportController();
$controller->initController($upload, service('response', null, false), service('logger'));
$write = static fn (array $rows) => writeEmployeeDirectory($upload->workbookPath, $rows);
$first = ['AB 001', 'Test', 'M', 'One', 'Test M One', 'one@example.test', '05/Aug/2026', '', '', '',
    '  SUPERVISOR  ', 'Clinic', 'ALLOWED', '<sample>', 'Full Time'];
$second = ['AB 002', 'Test', '', 'Two', 'Test Two', 'two@example.test', 46400, '', '', '', '', 'Clinic', 'Allowed', '', ''];
$drafts = static fn () => $db->table('hr_employee_onboarding')->where($scope);
$preview = static function () use ($upload, $controller, $company): string {
    $upload->setMethod('POST');
    $controller->preview($company);
    $upload->setMethod('GET');
    return $controller->index($company)->getBody();
};
$submit = static function (string $token) use ($upload, $controller, $company): void {
    $upload->setMethod('POST')->setGlobal('post', ['token' => $token, 'branch_id' => '9999']);
    $controller->confirm($company);
};
try {
    $before = $drafts()->countAllResults();
    $db->table('hr_org_catalog')->insert($scope + ['kind' => 'designation', 'name' => 'Supervisor', 'permissions' => '[]']);
    $designationId = (int) $db->insertID();
    $db->table('hr_org_catalog')->insert($scope + ['kind' => 'department', 'name' => 'Operations', 'permissions' => '[]']);
    $upload->setMethod('GET');
    $route = new CodeIgniter\Router\Router(service('routes'), $upload);
    $route->handle("organization/$company/employees/import/sample.xlsx");
    check($route->methodName() === 'sample' && in_array('session', $route->getFilters(), true),
        'Sample download requires a session');
    check(str_contains($controller->index($company)->getBody(), 'Download sample Excel'), 'Import page links to the sample');
    $sample = $controller->sample($company);
    check($sample instanceof CodeIgniter\HTTP\DownloadResponse
        && str_contains($sample->getHeaderLine('Cache-Control'), 'no-store'), 'Sample is a private download');
    ob_start();
    $sample->sendBody();
    file_put_contents($upload->workbookPath, ob_get_clean());
    $examples = (new EmployeeWorkbook())->rows($upload->workbookPath);
    check(count($examples) === 2 && array_keys($examples[2]) === EmployeeWorkbook::DIRECTORY_HEADERS
        && array_unique(array_column($examples, 'Location')) === ['Allowed']
        && str_contains($preview(), 'Import 2 drafts') && $drafts()->countAllResults() === $before,
        'Sample round-trips through review using only permitted branches without creating drafts');
    $reviewToken = session()->getTempdata('employee_directory_review')['token'];
    check($controller->sample($company) instanceof CodeIgniter\HTTP\DownloadResponse
        && session()->getTempdata('employee_directory_review')['token'] === $reviewToken, 'Download preserves review');
    $denied = new EmployeeImportController();
    $denied->initController($upload, service('response', null, false), service('logger'));
    check($denied->sample($company + 999)->getStatusCode() === 403, 'Deny downloads outside organization access');
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, array_replace($first, [10 => 'Operations'])]);
    $html = $preview();
    check(str_contains($html, 'Job Role does not match an existing designation') && ! str_contains($html, '/import/confirm'),
        'A department alone cannot satisfy the designation lookup');
    $admin->saveOrganization($adminId, 'company', null, [
        'tenant_id' => $tenant, 'name' => 'Other Clinic', 'country' => 'IN', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata',
    ]);
    $otherCompany = $db->table('hr_companies')->where(['tenant_id' => $tenant, 'name' => 'Other Clinic'])->get()->getRow()->id;
    $db->table('hr_org_catalog')->insert(['tenant_id' => $tenant, 'company_id' => $otherCompany,
        'kind' => 'designation', 'name' => 'Operations', 'permissions' => '[]']);
    check(str_contains($preview(), 'Job Role does not match an existing designation'), 'Ignore another company’s designation');
    $db->table('hr_org_catalog')->insert($scope + ['kind' => 'designation', 'name' => ' Supervisor', 'permissions' => '[]']);
    $ambiguousId = (int) $db->insertID();
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, $first]);
    check(str_contains($preview(), 'Job Role matches multiple designations'), 'Normalized names must resolve uniquely');
    $db->table('hr_org_catalog')->where($scope + ['id' => $ambiguousId])->update(['name' => 'Other Supervisor']);
    $bad = array_replace($second, [5 => 'ONE@example.test', 6 => '31/Feb/2026', 11 => 'Different', 12 => 'Private']);
    $clean = array_replace($second, [0 => 'AB 003', 5 => 'three@example.test']);
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, $clean, $first, $bad]);
    $html = $preview();
    check(preg_match('/<form[^>]+data-page-feedback[^>]*>(?:(?!<\/form>).)*name="employees_xlsx"/s', $html)
        && str_contains($html, '1 ready') && str_contains($html, '2 to fix')
        && str_contains($html, '>Error</span>') && str_contains($html, '>Ready</span>')
        && strpos($html, 'Row 4') < strpos($html, 'Row 2')
        && strpos($html, 'Row 2') < strpos($html, 'id="employee-import"'),
        'Review on the page lists errors before ready rows outside the upload dialog');
    check(str_contains($html, 'Duplicate work email') && str_contains($html, 'Location must match')
        && str_contains($html, 'Enter a valid start date.')
        && str_contains($html, 'Company must match') && ! str_contains($html, '/import/confirm')
        && ! str_contains($html, '<sample>'), 'Review shows multiple errors, escapes source data and blocks confirmation');
    $submit(session()->getTempdata('employee_directory_review')['token']);
    check($drafts()->countAllResults() === $before, 'Invalid upload cannot be committed directly');
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, $first, array_replace($second, [0 => 'ab 001'])]);
    check(str_contains($preview(), 'Duplicate Employee Id'), 'Case variants conflict within a workbook');
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, array_replace($first, [0 => str_repeat('1', 41)])]);
    check(str_contains($preview(), 'up to 40'), 'Invalid numbers block review instead of generating a replacement');
    $db->table('hr_companies')->where(['id' => $company, 'tenant_id' => $tenant])
        ->update(['employee_number_prefix' => 'HR-', 'employee_number_sequence' => 100]);
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, $first, array_replace($second, [0 => '00123'])]);
    $html = $preview();
    check(str_contains($html, 'Import 2 drafts') && str_contains($html, '05-08-2026')
        && $drafts()->countAllResults() === $before, 'A valid preview still creates no drafts');
    $stale = session()->getTempdata('employee_directory_review')['token'];
    check(str_contains($html, 'Designation · Supervisor'), 'Review shows the matched designation name');
    $catalog = static fn () => $db->table('hr_org_catalog')->where($scope + ['id' => $designationId]);
    $catalog()->update(['name' => 'Renamed']);
    $submit($stale);
    check($drafts()->countAllResults() === $before, 'Confirmation rechecks a renamed designation');
    $catalog()->update(['name' => 'Supervisor']);
    $preview();
    $submit($stale);
    check($drafts()->countAllResults() === $before, 'Replacing a file invalidates the old token');
    $token = session()->getTempdata('employee_directory_review')['token'];
    $submit($token);
    $submit($token);
    $saved = $drafts()->where('email', 'one@example.test')->get()->getRowArray();
    $profile = json_decode($saved['onboarding_profile'], true);
    check((int) $saved['designation_id'] === $designationId && $saved['manager_id'] === null && $saved['department_id'] === null
        && $drafts()->where('email', 'two@example.test')->get()->getRow()->designation_id === null,
        'Job Role sets only the designation and a blank cell leaves it unassigned');
    check($drafts()->countAllResults() === $before + 2 && (int) $saved['branch_id'] === $allowed
        && $saved['name'] === 'Test M One' && $profile['start_date'] === '2026-08-05'
        && $profile['employment_type'] === 'Full-time'
        && $saved['invite_id'] === null, 'Only one scoped batch is imported without sending invitations');
    check(str_contains($preview(), 'already used'), 'Rechecking a duplicate file detects existing employees');
    $numbers = new App\Modules\Employees\Models\EmployeeNumberModel($db);
    $numberFor = static function (string $email) use ($drafts, $numbers, $scope): string {
        $draft = $drafts()->where('email', $email)->get()->getRowArray();
        return $numbers->assignedTo($scope + ['onboarding_id' => $draft['id']])['number'];
    };
    check($numberFor('one@example.test') === 'AB 001' && $numberFor('two@example.test') === '00123',
        'Column A preserves spaces and leading zeros without the organization prefix');
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, array_replace($clean, [0 => 'ab 001'])]);
    $html = $preview();
    check(str_contains($html, 'employee number is already in use') && ! str_contains($html, '/import/confirm'),
        'Existing numbers block import even with a different email and case');
    $write([['first_name', 'last_name', 'email', 'branch_id', 'start_date'], ['Test', 'Three', 'three@example.test', $allowed, '05-08-2026']]);
    $preview();
    check(session()->getTempdata('employee_directory_review') === null
        && str_contains(session()->getFlashdata('admin_error'), '15 employee directory headings'), 'Reject the old five-column workbook');
    $write([EmployeeWorkbook::DIRECTORY_HEADERS, array_replace($first, [0 => 'AB 003', 5 => 'three@example.test'])]);
    $upload->filename = 'directory.csv';
    $preview();
    check(session()->getTempdata('employee_directory_review') === null
        && str_contains(session()->getFlashdata('admin_error'), '.xlsx'), 'Reject the old CSV upload');
    $upload->filename = 'directory.xlsx';
    check(str_contains($preview(), 'Import 1 draft'), 'Directory workbook previews');
    $pending = session()->getTempdata('employee_directory_review');
    $upload->setMethod('POST')->setGlobal('post', ['token' => $pending['token']]);
    $controller->discard($company);
    check(session()->getTempdata('employee_directory_review') === null, 'Discard removes the review');
    $preview();
    $pending = session()->getTempdata('employee_directory_review');
    foreach (['actor' => $adminId, 'branches' => [$private], 'expires' => time() - 1] as $key => $changed) {
        session()->setTempdata('employee_directory_review', [$key => $changed] + $pending, 900);
        $submit($pending['token']);
        check($drafts()->countAllResults() === $before + 2, 'Wrong actor, changed scope and expired reviews are rejected');
    }
    session()->setTempdata('employee_directory_review', $pending, 900);
    importEmployeeFixture($db, $scope, (int) $hr->id, [
        ['Test', 'Other', 'three@example.test', $allowed, '05-08-2026'],
    ]);
    $submit($pending['token']);
    check($drafts()->countAllResults() === $before + 3 && session()->getTempdata('employee_directory_review') !== null
        && str_contains($controller->index($company)->getBody(), 'already used'),
        'An email taken after review blocks confirmation and becomes a visible row error');
    $write([EmployeeWorkbook::DIRECTORY_HEADERS,
        array_replace($first, [0 => '', 5 => 'auto@example.test']),
        array_replace($second, [0 => 'HR-102', 5 => 'reserved@example.test']),
    ]);
    check(str_contains($preview(), 'Automatic'), 'Preview identifies blank numbers');
    $submit(session()->getTempdata('employee_directory_review')['token']);
    check($numberFor('auto@example.test') === 'HR-103' && $numberFor('reserved@example.test') === 'HR-102',
        'Automatic numbering skips a later supplied number in the same file');
    echo "Passed employee file review, numbering, scope, duplicate, replacement, confirmation and replay checks.\n";
    require __DIR__ . '/manager-import-review.php';
} finally {
    unlink($upload->workbookPath);
}

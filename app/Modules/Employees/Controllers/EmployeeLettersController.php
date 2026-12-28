<?php

namespace App\Modules\Employees\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeLettersController extends EmployeeRecordController
{
    private const TITLES = ['offer' => 'Offer letter', 'experience' => 'Experience letter', 'salary' => 'Salary certificate'];

    public function index(int $companyId, int $employeeId, string $type = 'employee')
    {
        $draft = $type === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, 'employee_documents', $draft);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = $this->path($companyId, $employeeId, $draft);
        $types = array_filter(self::TITLES, fn (string $kind): bool => $this->available($data, $kind, $draft), ARRAY_FILTER_USE_KEY);
        $rows = [];
        foreach ($types as $kind => $title) {
            $rows[] = ['name' => $title, 'cells' => [], 'actions' => [[
                'label' => 'Open printable letter', 'href' => site_url($path . '/' . $kind), 'icon' => 'file', 'quiet' => true,
            ]]];
        }
        $collection = [
            'key' => 'employee-letters', 'heading' => 'Available letters', 'nameColumn' => 'Letter', 'columns' => [],
            'rows' => $rows, 'meta' => RecordQuery::countLabel(count($rows), count($rows), 'letter', 'letters'),
            'empty' => 'No employment letters are available for this employee status and your permissions.',
        ];
        return $this->employeePage($data + compact('collection') + $this->sectionSummary($data, 'letters', ['Available letters' => count($rows)], $draft), 'letters');
    }

    public function printLetter(int $companyId, int $employeeId, string $kind, string $type = 'employee')
    {
        $draft = $type === 'onboarding';
        try {
            $data = $this->record($companyId, $employeeId, 'employee_documents', $draft);
            if (! isset(self::TITLES[$kind]) || ! $this->available($data, $kind, $draft)) {
                throw new DomainException('This letter type is unavailable for the employee.');
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $employee = $data['employee'];
        $org = $data['org'];
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $masters = array_column((new OrganizationReadModel())->catalog($data['scope'], 'designation'), 'name', 'id');
        $start = $profile['start_date'] ?? '';
        $role = $masters[$employee['designation_id']] ?? '';
        $today = (new DateTimeImmutable('today', new DateTimeZone($org['timezone'])))->format('Y-m-d');
        $fields = ['Employee' => $employee['name'], 'Designation' => $role, 'Joining date' => display_date($start)];
        if ($kind === 'experience') {
            $fields['Recorded exit date'] = display_date((new EmployeeHistoryModel())->currentExitDates($employee)[$employeeId] ?? null);
        }
        if ($kind === 'salary') {
            $salary = (new EmployeeSalaryModel())->effectiveForEmployee($data['scope'] + ['employee_id' => $employeeId], substr($today, 0, 7) . '-01', $org['currency']);
            if ($salary === null) {
                return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')
                    ->setBody('Record a current salary before preparing a salary certificate.');
            }
            $minor = (int) $salary['monthly_minor'];
            $fields['Fixed monthly salary'] = $salary['currency'] . ' ' . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
            $fields['Salary effective month'] = substr($salary['effective_month'], 0, 7);
        }
        $title = self::TITLES[$kind];
        $intro = match ($kind) {
            'offer' => 'We are pleased to offer you employment, subject to the applicable employment agreement and authorized signature.',
            'experience' => 'This letter confirms the employment dates recorded by the company.',
            'salary' => 'This letter confirms the fixed monthly salary recorded by the company on the date shown.',
        };
        $company = $org['name'];
        $fields = array_filter($fields, 'strlen');
        (new Administration(db_connect()))->record((int) auth()->id(), 'employee_letter.rendered', $employeeId, $employee, null,
            ['kind' => $kind, 'onboarding' => $draft]);
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Employees\Views\letter_print', compact('fields', 'title', 'intro', 'company', 'today')));
    }

    private function available(array $data, string $kind, bool $draft): bool
    {
        $employee = $data['employee'];
        return match ($kind) {
            'offer' => $draft,
            'experience' => ! $draft && (new EmployeeHistoryModel())->hasExited($employee),
            'salary' => ! $draft && (bool) $employee['active'] && in_array('payroll_inputs', $data['permissions'], true),
            default => false,
        };
    }

    private function path(int $companyId, int $id, bool $draft): string
    {
        return "organization/$companyId/employees/" . ($draft ? "onboarding/$id" : $id) . '/letters';
    }
}

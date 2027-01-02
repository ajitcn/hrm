<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class PayrollBatch
{
    public const HEADERS = ['Employee Number', 'Incentive', 'Bonus', 'Deduction', 'Reason'];
    private const TYPES = ['Incentive' => 'incentive', 'Bonus' => 'bonus', 'Deduction' => 'deduction'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function preview(array $scope, int $actor, string $month, string $currency, array $rows): array
    {
        if (! PayrollPreparation::month($month, new \DateTimeZone('UTC')) || ! in_array($currency, ['INR', 'BDT'], true)
            || ! $rows || count($rows) > 250 || (new PayrollFinalRunModel($this->db))->locked($scope, "$month-01")) {
            throw new DomainException('Choose an open payroll month and provide 1 to 250 data rows.');
        }
        $model = new PayrollInputModel($this->db);
        $byNumber = $existing = $seen = $items = $errors = [];
        foreach ($model->employeeOptions($scope, $actor) as $person) {
            if ($person['active'] && $person['number'] !== null) {
                $byNumber[mb_strtoupper(trim($person['number']))][] = $person;
            }
        }
        foreach ($model->monthEvidence($scope, "$month-01") as $entry) {
            $existing[$entry['employee_id']][$entry['category']][(int) $entry['amount_minor']] = true;
        }
        $totals = array_fill_keys(array_keys(self::TYPES), 0);
        foreach ($rows as $line => $row) {
            $number = mb_strtoupper(trim($row['Employee Number']));
            $people = $byNumber[$number] ?? [];
            if ($number === '' || count($people) !== 1 || isset($seen[$number])) {
                $errors[] = [$line, 'Use a unique, eligible employee number once per sheet.'];
                continue;
            }
            $seen[$number] = true;
            $person = $people[0];
            $id = (int) $person['id'];
            $reason = trim($row['Reason']);
            if ($reason === '' || mb_strlen($reason) > 250) {
                $errors[] = [$line, 'Provide a reason of up to 250 characters.'];
                continue;
            }
            $filled = false;
            foreach (self::TYPES as $label => $category) {
                $value = trim($row[$label]);
                if ($value === '') {
                    continue;
                }
                if (! preg_match('/\A\d{1,8}(?:\.\d{1,2})?\z/', $value)) {
                    $errors[] = [$line, "$label must be a non-negative amount with at most two decimals."];
                    continue;
                }
                $minor = EmployeePayrollProfiles::minor($value);
                if (! $minor) {
                    continue;
                }
                $filled = true;
                // Identical reuploads use the same employee-scoped source reference, even after a withdrawal.
                $reference = "SHEET-$month-$category-$minor";
                if (isset($existing[$id][$category][$minor]) || $model->referenceExists($scope, $id, strtoupper($reference))) {
                    $errors[] = [$line, "$label matches an existing input. Review it individually."];
                    continue;
                }
                $totals[$label] += $minor;
                $items[] = [
                    'employee_id' => (string) $id, 'month' => $month, 'category' => $category, 'reference' => $reference,
                    'amount' => EmployeePayrollProfilePresenter::decimal($minor), 'input_reason' => $reason,
                    'employee' => $person['number'] . ' · ' . $person['name'], 'branch' => $person['branch_name'],
                    'previewBranch' => (int) $person['branch_id'],
                    'line' => $line, 'label' => $label,
                ];
            }
            if (! $filled) {
                $errors[] = [$line, 'Enter at least one positive amount.'];
            }
        }
        $totals = array_map(static fn (int $total) => EmployeePayrollProfilePresenter::money($total, $currency), $totals);
        return compact('items', 'errors', 'month', 'currency', 'rows', 'totals');
    }

    public static function grid(array $options, array $query, string $path, string $month): array
    {
        $fields = ['branch_name' => 'Branch', 'department' => 'Department', 'designation' => 'Designation'];
        $filters = ['month' => $month, 'sheet' => '1'];
        $choices = [];
        $eligible = array_filter($options, static fn ($person) => $person['active'] && trim($person['number'] ?? '') !== '');
        foreach ($fields as $key => $label) {
            $names = array_values(array_unique(array_filter(array_column($eligible, $key), static fn ($value) => $value !== null && $value !== '')));
            natcasesort($names);
            $choices[$key] = ['label' => $label, 'names' => $names];
            $filters[$key] = is_string($query[$key] ?? null) ? $query[$key] : '';
        }
        $filters['find'] = is_string($query['find'] ?? null) ? mb_substr(trim($query['find']), 0, 120) : '';
        $people = [];
        foreach ($eligible as $person) {
            foreach ($fields as $key => $label) {
                if ($filters[$key] !== '' && $person[$key] !== $filters[$key]) {
                    continue 2;
                }
            }
            if (mb_stripos($person['name'] . ' ' . $person['number'], $filters['find']) !== false) {
                $people[] = $person;
            }
        }
        $page = max(1, min(100000, (int) ($query['page'] ?? 1)));
        $rows = array_slice($people, 25 * ($page - 1), 25);
        $pager = ['page' => $page, 'more' => count($people) > $page * 25, 'filters' => $filters];
        return compact('rows', 'choices', 'filters', 'pager', 'month', 'path') + [
            'back' => site_url($path) . '?month=' . $month, 'post' => "$path/batch",
        ];
    }

    public static function manualRows(mixed $entries): array
    {
        if (! is_array($entries) || count($entries) > 25) {
            throw new DomainException('Reopen the monthly worksheet.');
        }
        $rows = [];
        foreach (array_values($entries) as $index => $entry) {
            if (! is_array($entry) || count($entry) !== 5 || count(array_filter($entry, 'is_string')) !== 5) {
                throw new DomainException('Check the worksheet entries.');
            }
            if (trim(implode('', array_slice($entry, 1))) !== '') {
                $rows[$index + 1] = array_combine(self::HEADERS, array_values($entry));
            }
        }
        return $rows;
    }

    public static function pending(array $scope, int $actor): ?array
    {
        $preview = session()->get('payroll_sheet');
        if (! $preview || $preview['expires'] <= time()) {
            if ($preview) {
                session()->remove('payroll_sheet');
            }
            return null;
        }
        return $preview['scope'] === $scope && $preview['actor'] === $actor ? $preview : null;
    }

    public function apply(array $scope, int $actor, array $preview): void
    {
        (new Administration($this->db))->write(function () use ($scope, $actor, $preview): void {
            $orgs = new OrganizationReadModel($this->db);
            $orgs->lock($scope);
            $org = $orgs->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            if (! $org || $org['currency'] !== $preview['currency']) {
                throw new DomainException('The organization changed. Preview the sheet again.');
            }
            $fresh = $this->preview($scope, $actor, $preview['month'], $org['currency'], $preview['rows']);
            if ($fresh['errors'] || ! $fresh['items'] || $fresh['items'] !== $preview['items']) {
                throw new DomainException('Inputs or employee details changed. Preview the sheet again.');
            }
            $writer = new PayrollInputs($this->db);
            foreach ($fresh['items'] as $item) {
                $writer->create($scope, $actor, $item + ['request_key' => bin2hex(random_bytes(16)), 'submission_state' => 'draft']);
            }
        });
    }
}

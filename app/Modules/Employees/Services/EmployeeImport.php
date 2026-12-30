<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;

use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\ContractedHours;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeeImport
{
    public const HEADERS = ['first_name', 'last_name', 'email', 'branch_id', 'start_date'];
    public const MAX_ROWS = 250;

    public function __construct(private BaseConnection $db)
    {
    }

    public function import(array $scope, int $actor, string $path, string $format = 'csv', ?array $branches = null): int
    {
        $rows = match ($format) {
            'csv' => $this->csvRows($path),
            'xlsx' => (new EmployeeWorkbook())->rows($path),
            default => throw new DomainException('Choose a CSV or Excel .xlsx file.'),
        };
        if ($rows === []) {
            throw new DomainException('The file contains no employee records.');
        }
        return $this->save($scope, $actor, $rows, $format, $branches);
    }

    private function csvRows(string $path): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new DomainException('The uploaded CSV could not be read.');
        }
        $rows = [];
        try {
            $header = fgetcsv($stream, escape: '');
            if ($header !== false) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            }
            if ($header !== self::HEADERS) {
                throw new DomainException('Use the employee CSV template and keep the column headings.');
            }
            $line = 1;
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                $line++;
                if ($row === [null]) {
                    continue;
                }
                if (count($row) !== count(self::HEADERS) || count($rows) >= self::MAX_ROWS) {
                    throw new DomainException("Check the columns on row $line. Import up to 250 employees at a time.");
                }
                $rows[$line] = array_combine(self::HEADERS, $row);
            }
        } finally {
            fclose($stream);
        }
        return $rows;
    }

    private function save(array $scope, int $actor, array $rows, string $format, ?array $branches): int
    {
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $actor, $rows, $admin, $format, $branches): int {
            $model = new EmployeeOnboardingModel($this->db);
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            $organization = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id'])
                ?? throw new DomainException('Select an active organization.');
            $hours = ContractedHours::fromOrganization($organization);
            $defaults = new PolicyDefaults($this->db);
            $numbers = new EmployeeNumber($this->db);
            $opening = (new OpeningLeave($this->db))->snapshot($scope, $actor);
            $openingSnapshot = json_encode($opening, JSON_THROW_ON_ERROR);
            $contacts = new EmployeeContacts($this->db, $scope);
            foreach ($rows as $line => $input) {
                try {
                    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/D', trim($input['start_date']), $date)) {
                        $input['start_date'] = $date[3] . '-' . $date[2] . '-' . $date[1];
                    }
                    $profile = EmployeeOnboardingProfile::fromInput($input);
                    if ($hours !== '') {
                        $profile['contracted_hours'] = $hours;
                    }
                    $name = $profile['first_name'] . ' ' . $profile['last_name'];
                    $email = strtolower(trim($input['email']));
                    $branch = filter_var($input['branch_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($branch === false || strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new DomainException('Enter a valid work email and branch ID.');
                    }
                    AdminAccess::requireBranch($branches, $branch);
                    if (mb_strlen($name) > 120) {
                        throw new DomainException('The full employee name must be at most 120 characters.');
                    }
                    $branchRecord = $organizations->activeBranch($scope, $branch)
                        ?? throw new DomainException('Select an active branch within this organization.');
                    $contacts->reserve($email, $profile['phone'] ?? '');
                    $id = $model->insert($scope + [
                        'branch_id' => $branch, 'name' => $name,
                        'email' => $email, 'onboarding_profile' => json_encode($profile, JSON_THROW_ON_ERROR),
                        'opening_leave_snapshot' => $openingSnapshot,
                    ] + $defaults->assignments($scope, $branchRecord, $profile['start_date']));
                    $numbers->save($admin, $actor, $scope + ['branch_id' => $branch], (int) $id, true, '');
                    $admin->record($actor, 'employee_onboarding.imported', (int) $id, $scope + ['branch_id' => $branch], null,
                        ['source' => $format, 'opening_leave_units' => $opening['units']]);
                } catch (DomainException $error) {
                    throw new DomainException("Row $line: " . $error->getMessage());
                } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
                    throw new DomainException("Row $line could not be saved. Check for a duplicate work email.");
                }
            }
            return count($rows);
        });
    }
}

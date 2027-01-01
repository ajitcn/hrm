<?php

namespace App\Modules\Employees\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\ContractedHours;
use App\Modules\Organizations\Services\EmploymentTypes;
use App\Modules\Organizations\Services\PolicyDefaults;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeeImport
{
    public const MAX_ROWS = 250;

    public function __construct(private BaseConnection $db)
    {
    }

    public function read(string $path): array
    {
        $rows = (new EmployeeWorkbook())->rows($path);
        if ($rows === []) {
            throw new DomainException('The file contains no employee records.');
        }
        foreach ($rows as $line => &$row) {
            if (! mb_check_encoding($row, 'UTF-8')) {
                throw new DomainException("Save the file as UTF-8. Check row $line.");
            }
            unset($row['Full Name'], $row['Month Of Start'], $row['Length Of Service']);
        }
        unset($row);
        if (strlen(serialize($rows)) > 1_500_000) {
            throw new DomainException('Split this file into smaller batches before reviewing.');
        }
        return $rows;
    }

    public function review(array $scope, array $rows, ?array $branches): array
    {
        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            throw new DomainException('Review a file with 1 to 250 employees.');
        }
        $organizations = new OrganizationReadModel($this->db);
        $organization = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id'])
            ?? throw new DomainException('Select an active organization.');
        $sites = $locations = [];
        foreach ($organizations->branches($scope, $branches) as $site) {
            if ($site['archived_at'] === null) {
                $sites[(int) $site['id']] = $site;
                $locations[mb_strtolower(trim($site['name']))][] = (int) $site['id'];
            }
        }
        $designations = [];
        foreach ($organizations->catalog($scope, 'designation') as $designation) {
            $designations[mb_strtolower(trim($designation['name']))][] = $designation;
        }
        $contacts = new EmployeeContacts($this->db, $scope);
        $numbers = new EmployeeNumber($this->db);
        $types = EmploymentTypes::options($organization);
        $hours = ContractedHours::fromOrganization($organization);
        $emails = $ids = [];
        foreach ($rows as $line => $row) {
            $emails[strtolower(trim($row['Work Email']))][] = $line;
            if (($row['Employee Id'] ?? '') !== '') {
                $ids[mb_strtolower($row['Employee Id'])][] = $line;
            }
        }
        $items = $drafts = [];
        foreach ($rows as $line => $row) {
            $errors = [];
            $input = $this->directoryInput($row, $organization, $locations, $types, $errors);
            $role = trim($row['Job Role']);
            $designationId = null;
            if ($role !== '') {
                $matches = $designations[mb_strtolower($role)] ?? [];
                if ($matches === []) {
                    $errors[] = 'Job Role does not match an existing designation in this organization.';
                } elseif (count($matches) > 1) {
                    $errors[] = 'Job Role matches multiple designations. Check the designation names.';
                } else {
                    $designationId = (int) $matches[0]['id'];
                    $role = $matches[0]['name'];
                }
            }
            $branch = filter_var($input['branch_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (! isset($sites[$branch])) {
                $errors[] = 'Location must match one available branch.';
            }
            $email = strtolower(trim($input['email']));
            if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid work email.';
            } elseif (count($emails[$email]) > 1) {
                $errors[] = 'Duplicate work email on rows ' . implode(', ', $emails[$email]) . '.';
            } else {
                try {
                    $contacts->reserve($email, '');
                } catch (DomainException $error) {
                    $errors[] = $error->getMessage();
                }
            }
            $number = $row['Employee Id'] ?? '';
            if ($number !== '' && count($ids[mb_strtolower($number)]) > 1) {
                $errors[] = 'Duplicate Employee Id in this sheet.';
            } else {
                try {
                    $numbers->checkImported($scope, $number);
                } catch (DomainException $error) {
                    $errors[] = $error->getMessage();
                }
            }
            $input['start_date'] = trim($input['start_date']);
            if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/D', $input['start_date'], $date)) {
                $input['start_date'] = $date[3] . '-' . $date[2] . '-' . $date[1];
            }
            $start = $input['start_date'];
            if ($start !== '' && ! AttendanceDates::validDate($start)) {
                $errors[] = 'Enter a valid start date.';
                $input['start_date'] = '';
            }
            $name = implode(' ', array_filter(array_map('trim', [
                $input['first_name'], $input['middle_name'] ?? '', $input['last_name'],
            ]), 'strlen'));
            if (mb_strlen($name) > 120) {
                $errors[] = 'The full name must be at most 120 characters.';
            }
            try {
                $profile = EmployeeOnboardingProfile::fromInput($input);
                if ($hours !== '') {
                    $profile['contracted_hours'] = $hours;
                }
                if (! empty($input['import_reference'])) {
                    $profile['import_reference'] = $input['import_reference'];
                }
            } catch (DomainException $error) {
                $errors[] = $error->getMessage();
            }
            if ($errors === []) {
                $drafts[$line] = compact('name', 'email', 'profile', 'branch', 'number', 'designationId');
            }
            $items[$line] = [
                'name' => $name, 'email' => $email, 'number' => $number, 'errors' => $errors,
                'role' => $role, 'designationId' => $designationId,
                'branch' => $sites[$branch]['name'] ?? $row['Location'],
                'start' => $start, 'type' => $input['employment_type'] ?? '',
                'reference' => $input['import_reference'] ?? [], 'company' => $row['Company'] ?? '',
            ];
        }
        $invalid = count($items) - count($drafts);
        // Bind confirmation to the exact preview, including resolved branch IDs.
        $signature = $invalid ? null : hash('sha256', serialize([$scope, $items, $drafts]));
        return compact('items', 'invalid', 'signature', 'drafts', 'sites');
    }

    public function confirm(array $scope, int $actor, array $rows, ?array $branches, ?string $signature): int
    {
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $actor, $rows, $admin, $branches, $signature): int {
            (new OrganizationReadModel($this->db))->lock($scope);
            $review = $this->review($scope, $rows, $branches);
            if ($signature === null || $review['signature'] === null || ! hash_equals($signature, $review['signature'])) {
                throw new DomainException('Review the file again and resolve all errors before importing.');
            }
            $model = new EmployeeOnboardingModel($this->db);
            $defaults = new PolicyDefaults($this->db);
            $numbers = new EmployeeNumber($this->db);
            $opening = (new OpeningLeave($this->db))->snapshot($scope, $actor);
            $openingSnapshot = json_encode($opening, JSON_THROW_ON_ERROR);
            // Reserve supplied numbers before a blank row can take one from the sequence.
            uasort($review['drafts'], static fn ($a, $b) => ($a['number'] === '') <=> ($b['number'] === ''));
            foreach ($review['drafts'] as $line => $draft) {
                $branch = $draft['branch'];
                $profile = $draft['profile'];
                try {
                    $id = $model->insert($scope + [
                        'branch_id' => $branch, 'name' => $draft['name'], 'designation_id' => $draft['designationId'],
                        'email' => $draft['email'], 'onboarding_profile' => json_encode($profile, JSON_THROW_ON_ERROR),
                        'opening_leave_snapshot' => $openingSnapshot,
                    ] + $defaults->assignments($scope, $review['sites'][$branch], $profile['start_date']));
                    $numbers->save($admin, $actor, $scope + ['branch_id' => $branch], (int) $id, true, $draft['number'], imported: true);
                    $admin->record($actor, 'employee_onboarding.imported', (int) $id, $scope + ['branch_id' => $branch], null,
                        ['source' => 'xlsx', 'designation_id' => $draft['designationId'], 'opening_leave_units' => $opening['units']]);
                } catch (DomainException $error) {
                    throw new DomainException("Row $line: " . $error->getMessage());
                } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
                    throw new DomainException("Row $line could not be saved. Check for a duplicate work email.");
                }
            }
            return count($rows);
        });
    }

    private function directoryInput(array $row, array $organization, array $locations, array $types, array &$errors): array
    {
        if (mb_strtolower($row['Company']) !== mb_strtolower(trim($organization['name']))) {
            $errors[] = 'Company must match the selected organization.';
        }
        $matches = $locations[mb_strtolower($row['Location'])] ?? [];
        $type = $row['Employment Type'];
        if ($type !== '' && ! in_array($type, $types, true)) {
            $key = static fn (string $text): string => mb_strtolower(str_replace('-', ' ', $text));
            $choices = array_values(array_filter($types, static fn (string $option): bool => $key($option) === $key($type)));
            if (count($choices) !== 1) {
                $errors[] = 'Choose an employment type from General settings.';
            } else {
                $type = $choices[0];
            }
        }
        // Job references never assign a role or reporting relationship.
        $reference = [];
        foreach (['Reports To', 'Continuous Service Date'] as $field) {
            if (mb_strlen($row[$field]) > 160) {
                $errors[] = "Use at most 160 characters for $field.";
            } elseif ($row[$field] !== '') {
                $reference[$field] = $row[$field];
            }
        }
        return [
            'first_name' => $row['First Name'], 'middle_name' => $row['Middle Name'], 'last_name' => $row['Last Name'],
            'email' => $row['Work Email'], 'branch_id' => count($matches) === 1 ? $matches[0] : null,
            'start_date' => $row['Start Date'], 'employment_type' => $type, 'import_reference' => $reference,
        ];
    }
}

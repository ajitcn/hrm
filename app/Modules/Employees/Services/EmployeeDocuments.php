<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeDocumentModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeDocuments
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(private BaseConnection $db)
    {
    }

    public function upload(array $employee, int $actor, string $name, string $contents, bool $onboarding = false, ?int $category = null, string $expires = ''): void
    {
        if ($name === '' || mb_strlen($name) > 120) {
            throw new DomainException('Enter a document title and choose a PDF up to 2 MB.');
        }
        $protected = $this->protectPdf($contents);
        $metadata = $this->metadata($employee, $category, $expires);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $name, $protected, $metadata, $onboarding): void {
            $employee = $this->lockOwner($employee, $onboarding);
            // Keep file content out of the public filesystem, routes and audit log.
            $id = (new EmployeeDocumentModel($this->db, onboarding: $onboarding))->addForEmployee($employee, [
                'actor_id' => $actor, 'created_at' => Administration::now(),
                'name' => $name, 'mime' => 'application/pdf', 'contents' => $protected, 'encrypted' => 1,
            ] + $metadata);
            $admin->record($actor, 'employee_document.uploaded', $id, $employee, null, [
                ($onboarding ? 'onboarding_id' : 'employee_id') => $employee['id'],
            ]);
        });
    }

    public function updateExpiry(array $employee, int $actor, int $id, bool $onboarding, string $expected, string $expires, string $reason): void
    {
        $this->validateExpiryChange($expires, $reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $id, $onboarding, $expected, $expires, $reason): void {
            $owner = $this->lockOwner($employee, $onboarding);
            $model = new EmployeeDocumentModel($this->db, onboarding: $onboarding);
            $before = $this->currentVersion($model, $owner, $id, $expected);
            if ($before['expires_on'] === $expires) {
                return;
            }
            $model->updateMetadata($owner, $id, ['expires_on' => $expires]);
            $admin->record($actor, 'employee_document.metadata_updated', $id, $owner,
                ['expires_on' => $before['expires_on']], ['expires_on' => $expires, 'reason' => $reason]);
        });
    }

    public function replace(array $employee, int $actor, int $id, bool $onboarding, string $expected, string $expires, string $contents, string $reason): void
    {
        $this->validateExpiryChange($expires, $reason);
        $protected = $this->protectPdf($contents);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $id, $onboarding, $expected, $expires, $protected, $reason): void {
            $owner = $this->lockOwner($employee, $onboarding);
            $model = new EmployeeDocumentModel($this->db, onboarding: $onboarding);
            $before = $this->currentVersion($model, $owner, $id, $expected);
            $now = Administration::now();
            // Archive and insert together so validation, replay or an insert failure cannot lose the previous PDF.
            if (! $model->archive($owner, $id, $now)) {
                throw new DomainException('A document on legal hold cannot be replaced.');
            }
            $newId = $model->addForEmployee($owner, [
                'actor_id' => $actor, 'created_at' => $now,
                'name' => $before['name'], 'category_id' => $before['category_id'], 'expires_on' => $expires,
                'mime' => 'application/pdf', 'contents' => $protected, 'encrypted' => 1, 'employee_visible' => 0,
            ]);
            if ($newId < 1) {
                throw new DomainException('The replacement could not be saved.');
            }
            $admin->record($actor, 'employee_document.replaced', $id, $owner,
                ['expires_on' => $before['expires_on'], 'archived_at' => null],
                ['replacement_document_id' => $newId, 'expires_on' => $expires, 'archived_at' => $now, 'reason' => $reason,
                    ($onboarding ? 'onboarding_id' : 'employee_id') => $owner['id']]);
        });
    }

    public function edit(array $employee, int $actor, int $id, bool $onboarding, ?int $category, string $expires): void
    {
        $metadata = $this->metadata($employee, $category, $expires);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $id, $onboarding, $metadata): void {
            $employee = $this->lockOwner($employee, $onboarding);
            $model = new EmployeeDocumentModel($this->db, onboarding: $onboarding);
            $before = $model->downloadable($employee, $id) ?? throw new DomainException('Select an active document for this employee.');
            $model->updateMetadata($employee, $id, $metadata);
            $admin->record($actor, 'employee_document.metadata_updated', $id, $employee, array_intersect_key($before, $metadata), $metadata);
        });
    }

    public function archive(array $employee, int $actor, int $id, bool $onboarding = false): void
    {
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $id, $onboarding): void {
            $employee = $this->lockOwner($employee, $onboarding);
            $model = new EmployeeDocumentModel($this->db, onboarding: $onboarding);
            if (! $model->archive($employee, $id, Administration::now())) {
                throw new DomainException('Select an active document without a legal hold.');
            }
            $admin->record($actor, 'employee_document.archived', $id, $employee, null, [
                ($onboarding ? 'onboarding_id' : 'employee_id') => $employee['id'],
            ]);
        });
    }

    public function controls(array $employee, int $actor, int $id, bool $draft, bool $share, bool $hold, string $reviewOn): void
    {
        if ($reviewOn !== '' && ! AttendanceDates::validDate($reviewOn)) {
            throw new DomainException('Enter a valid retention review date.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $actor, $id, $draft, $share, $hold, $reviewOn, $admin): void {
            $employee = $this->lockOwner($employee, $draft);
            $documents = new EmployeeDocumentModel($this->db, onboarding: $draft);
            $before = $documents->controlRecord($employee, $id) ?? throw new DomainException('Select a document for this employee.');
            if ($share && ! $before['encrypted']) {
                throw new DomainException('Encrypt this legacy document before sharing it.');
            }
            $values = [
                'employee_visible' => (int) ($share && ! $draft && $before['archived_at'] === null),
                'legal_hold' => (int) $hold, 'retention_review_on' => $reviewOn === '' ? null : $reviewOn,
            ];
            $documents->updateControls($employee, $id, $values);
            $admin->record($actor, 'employee_document.controls_updated', $id, $employee, $before, $values);
        });
    }

    public function categories(array $scope): array
    {
        $organization = array_intersect_key($scope, ['tenant_id' => true, 'company_id' => true]);
        return array_column((new OrganizationReadModel($this->db))->catalog($organization, 'document'), 'name', 'id');
    }

    public static function expiryStatus(?string $expiry, DateTimeImmutable $today): string
    {
        if ($expiry === null) {
            return 'No expiry';
        }
        if ($expiry < $today->format('Y-m-d')) {
            return 'Expired';
        }
        return $expiry <= $today->modify('+30 days')->format('Y-m-d') ? 'Due within 30 days' : 'Current';
    }

    public function expiring(array $scope, ?array $branches = null): array
    {
        $upper = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+31 days')->format('Y-m-d');
        $categories = $this->categories($scope);
        $rows = [];
        foreach ([false, true] as $draft) {
            foreach ((new EmployeeDocumentModel($this->db, onboarding: $draft))->expiryCandidates($scope, $upper, $branches) as $row) {
                $today = new DateTimeImmutable('today', new DateTimeZone($row['timezone']));
                $status = self::expiryStatus($row['expires_on'], $today);
                if ($status !== 'Current') {
                    $rows[] = $row + ['status' => $status, 'category' => $categories[$row['category_id']] ?? 'Uncategorized',
                        'daysUntil' => (int) $today->diff(new DateTimeImmutable($row['expires_on'], $today->getTimezone()))->format('%r%a'),
                        'recordPath' => ($draft ? 'onboarding/' : '') . $row['owner_id'] . '/documents', 'onboarding' => $draft];
                }
            }
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['expires_on'], $b['expires_on']));

        return $rows;
    }

    public function forSelfService(array $employee): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone($employee['timezone']));
        return array_map(static fn (array $row): array => $row + [
            'status' => self::expiryStatus($row['expires_on'], $today),
            'due' => $row['expires_on'] !== null && $row['expires_on'] <= $today->modify('+30 days')->format('Y-m-d'),
        ], (new EmployeeDocumentModel($this->db))->shared($employee));
    }

    public function retentionDue(array $scope, ?array $branches = null): array
    {
        $upper = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
        $categories = $this->categories($scope);
        $rows = [];
        foreach ([false, true] as $draft) {
            foreach ((new EmployeeDocumentModel($this->db, onboarding: $draft))->retentionCandidates($scope, $upper, $branches) as $row) {
                $today = new DateTimeImmutable('today', new DateTimeZone($row['timezone']));
                if ($row['retention_review_on'] <= $today->format('Y-m-d')) {
                    $rows[] = $row + [
                        'status' => $row['legal_hold'] ? 'Legal hold' : 'Review due',
                        'category' => $categories[$row['category_id']] ?? 'Uncategorized',
                        'recordPath' => ($draft ? 'onboarding/' : '') . $row['owner_id'] . '/documents',
                        'onboarding' => $draft,
                        'expires_on' => $row['retention_review_on'],
                    ];
                }
            }
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['expires_on'], $b['expires_on']));
        return $rows;
    }

    private function metadata(array $employee, ?int $category, string $expires): array
    {
        if ($category !== null && ! isset($this->categories($employee)[$category])) {
            throw new DomainException('Select a document category from this organization.');
        }
        if ($expires !== '' && ! AttendanceDates::validDate($expires)) {
            throw new DomainException('Enter a valid document expiry date.');
        }

        return ['category_id' => $category, 'expires_on' => $expires === '' ? null : $expires];
    }

    private function protectPdf(string $contents): string
    {
        if (strlen($contents) > self::MAX_BYTES || ! str_starts_with($contents, '%PDF-')
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== 'application/pdf') {
            throw new DomainException('Choose a valid PDF up to 2 MB.');
        }
        (new PrivateUploadScanner())->verify($contents);
        return (new EmployeeRecordEncryption())->seal($contents);
    }

    private function validateExpiryChange(string $expires, string $reason): void
    {
        if (! AttendanceDates::validDate($expires)) {
            throw new DomainException('Enter a valid document expiry date.');
        }
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Enter a reason of up to 500 characters.');
        }
    }

    private function currentVersion(EmployeeDocumentModel $model, array $employee, int $id, string $expected): array
    {
        $current = $model->activeDetails($employee, $id) ?? throw new DomainException('Select an active document for this employee.');
        if (($current['expires_on'] ?? '') !== $expected) {
            throw new DomainException('The expiry date changed. Refresh the queue before trying again.');
        }
        return $current;
    }

    private function lockOwner(array $employee, bool $onboarding): array
    {
        if ($onboarding) {
            $draft = (new EmployeeOnboardingModel($this->db))->lockPending($employee, (int) $employee['id']);
            if ((int) $draft['branch_id'] !== (int) $employee['branch_id']) {
                throw new DomainException('The employee’s branch changed. Refresh and try again.');
            }
            return $draft;
        }
        return (new EmployeeModel($this->db))->lockAtExpectedBranch($employee, (int) $employee['id']);
    }
}

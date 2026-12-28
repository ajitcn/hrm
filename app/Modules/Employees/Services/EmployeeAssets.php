<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeAssetModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeAssets
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function assign(array $scope, int $employeeId, int $actor, string $tag, string $name, string $reason, string $key): void
    {
        $tag = strtoupper(trim($tag));
        $name = trim($name);
        $reason = $this->reason($reason);
        if (! preg_match('~\A[A-Z0-9][A-Z0-9._/-]{0,39}\z~', $tag) || $name === '' || mb_strlen($name) > 100) {
            throw new DomainException('Enter an asset name and a tag up to 40 characters using letters, digits, dots, underscores, slashes or hyphens.');
        }
        if (! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Reload the assignment form before saving.');
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $employeeId, $actor, $tag, $name, $reason, $key): void {
            $employee = $this->lockEmployee($scope, $employeeId, $actor);
            $model = new EmployeeAssetModel($this->db);
            $existing = $model->byRequest($employee, $key);
            if ($existing !== null) {
                if ((int) $existing['assigned_by'] === $actor && $existing['asset_tag'] === $tag
                    && $existing['asset_name'] === $name && $existing['assignment_reason'] === $reason) {
                    return;
                }
                throw new DomainException('Reload the assignment form before assigning a different asset.');
            }

            if (! $employee['active'] || (new EmployeeHistoryModel($this->db))->hasExited($employee)) {
                throw new DomainException('Assign assets to active employees only.');
            }
            if ($model->tagInUse($scope, $tag)) {
                throw new DomainException('That asset tag already has an outstanding assignment in this organization.');
            }
            $instant = Administration::now();
            $date = $this->localDate($employee, $instant);
            $id = (int) $model->insert($scope + [
                'employee_id' => $employeeId, 'asset_tag' => $tag, 'active_tag' => $tag, 'asset_name' => $name,
                'assigned_by' => $actor, 'assigned_at' => $instant, 'assigned_on' => $date,
                'assignment_reason' => $reason, 'request_key' => $key,
            ]);

            $offboarding = new EmployeeOffboardingModel($this->db);
            $case = $offboarding->latest($employee);
            $reopened = ($case['state'] ?? '') === 'notice' && ((int) $case['clearance'] & EmployeeOffboarding::ASSET_CLEARANCE) !== 0;
            if ($reopened) {
                $offboarding->revise($employee, $case, ['clearance' => (int) $case['clearance'] & ~EmployeeOffboarding::ASSET_CLEARANCE]);
            }
            (new EmployeeHistoryModel($this->db))->append($employee, $actor, 'asset_assigned', $date, [
                'asset' => "$name · $tag", 'reason' => $reason,
            ]);
            $admin->record($actor, 'employee_asset.assigned', $id, $employee, null, [
                'employee_id' => $employeeId, 'asset_tag' => $tag, 'assigned_on' => $date, 'reason' => $reason,
                'reopened_asset_clearance' => $reopened,
            ]);
        });
    }

    public function recordReturn(array $scope, int $employeeId, int $assetId, int $actor, string $reason): void
    {
        $reason = $this->reason($reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $employeeId, $assetId, $actor, $reason): void {
            $employee = $this->lockEmployee($scope, $employeeId, $actor);
            $model = new EmployeeAssetModel($this->db);
            $asset = $model->findAssignment($employee, $assetId);
            if ($asset['returned_at'] !== null) {
                if ((int) $asset['returned_by'] === $actor && $asset['return_reason'] === $reason) {
                    return;
                }
                throw new DomainException('A return is already recorded for this assignment.');
            }
            $instant = Administration::now();
            $date = $this->localDate($employee, $instant);
            $model->recordReturn($employee, $assetId, [
                'returned_at' => $instant, 'returned_on' => $date, 'returned_by' => $actor, 'return_reason' => $reason,
            ]);
            (new EmployeeHistoryModel($this->db))->append($employee, $actor, 'asset_returned', $date, [
                'asset' => $asset['asset_name'] . ' · ' . $asset['asset_tag'], 'reason' => $reason,
            ]);
            $admin->record($actor, 'employee_asset.returned', $assetId, $employee, ['returned_at' => null], [
                'employee_id' => $employeeId, 'asset_tag' => $asset['asset_tag'], 'returned_at' => $instant, 'reason' => $reason,
            ]);
        });
    }

    private function lockEmployee(array $scope, int $employeeId, int $actor): array
    {
        $employees = new EmployeeModel($this->db);
        // Exit and notice clearance take the same lock before checking outstanding custody.
        $employees->lockForChange($scope, $employeeId);
        $employee = $employees->requireInOrganization($scope, $employeeId);
        if ((int) $employee['user_id'] === $actor) {
            throw new DomainException('Ask another administrator to manage your asset records.');
        }
        return $employee;
    }

    private function localDate(array $employee, string $instant): string
    {
        $zone = (new OrganizationReadModel($this->db))->branchTimezone($employee, (int) $employee['branch_id'])
            ?? throw new DomainException('The employee’s home branch could not be found.');
        return (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone($zone))->format('Y-m-d');
    }

    private function reason(string $value): string
    {
        $reason = trim($value);
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }
        return $reason;
    }
}

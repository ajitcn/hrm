<?php

namespace App\Modules\Leave\Controllers;

use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Leave\Services\LeaveReviewAccess;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

abstract class LeaveController extends OrganizationController
{
    protected function authorizeManagement(int $companyId): array
    {
        [$org, $scope, $permissions] = $this->authorize($companyId, 'leave');
        (new LeaveReviewAccess(db_connect(), $org, (int) auth()->id()))->requireManagement();
        return [$org, $scope, $permissions];
    }

    protected function authorizeBalances(int $companyId): array
    {
        [$org, $scope, $permissions] = $this->authorize($companyId, 'leave');
        $branches = (new LeaveReviewAccess(db_connect(), $org, (int) auth()->id()))->balanceBranches();
        if ($branches === []) {
            throw new DomainException('Leave balance management access is required.');
        }
        return [$org, $scope, $permissions, $branches];
    }

    protected function leavePage(array $org, array $permissions, string $view, array $data)
    {
        return $this->page($data + [
            'org' => $org, 'permissions' => $permissions, 'section' => 'leave',
            'featureView' => sprintf('App\Modules\Leave\Views\%s', $view),
            'navigationKey' => match ($view) {
                'org_holidays' => 'holidays',
                'org_leave_setup', 'org_leave_policies' => 'leave-setup',
                'org_leave_rules' => 'leave-rules',
                'org_leave_credits' => 'leave-credits',
                'org_leave_routing' => 'leave-routing',
                default => 'leave',
            },
        ]);
    }

    protected function leaveChange(string $url, callable $operation)
    {
        $redirect = redirect()->to($url);
        try {
            return $redirect->with('admin_notice', $operation());
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Organization leave write failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the change. Check the current record before retrying.');
        }
    }
}

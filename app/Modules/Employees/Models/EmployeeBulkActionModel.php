<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeBulkActionModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_bulk_actions';

    public function completed(array $scope, int $actor, string $token): bool
    {
        return $this->inOrganization($scope)->where(['actor_id' => $actor, 'token' => $token])->countAllResults() > 0;
    }

    public function complete(array $scope, int $actor, string $token, string $action, string $time): void
    {
        $this->inOrganization($scope)->insert($scope + ['actor_id' => $actor, 'token' => $token, 'action' => $action, 'completed_at' => $time]);
    }
}

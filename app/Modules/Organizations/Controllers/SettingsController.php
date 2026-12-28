<?php

namespace App\Modules\Organizations\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Employees\Services\EmployeeNumber;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Leave\Services\LeaveRenewalPresenter;
use App\Modules\Leave\Services\OpeningLeave;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\ContractedHours;
use App\Modules\Organizations\Services\EmploymentTypes;
use DateTimeZone;
use DomainException;

final class SettingsController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeAction($id, 'settings', 'view');
        } catch (DomainException) {
            return $this->denied();
        }

        $section = 'settings';
        $canManageLeave = OpeningLeave::canManage($permissions);
        $trackedLeaveTypes = $canManageLeave ? (new LeaveTypeModel())->tracked($scope) : [];
        $openingFields = OpeningLeave::fields($trackedLeaveTypes);
        $data = compact('org', 'section', 'permissions') + [
            'canUpdate' => ModuleActionAccess::allows($permissions, 'settings', 'update'),
            'defaultContractedHours' => ContractedHours::fromOrganization($org),
            'contractedHoursOptions' => implode("\n", ContractedHours::savedOptions($org)),
            'employmentTypeOptions' => implode("\n", EmploymentTypes::options($org)),
            'timezoneOptions' => DateTimeZone::listIdentifiers(),
            'canManageLeave' => $canManageLeave,
            'openingFields' => $openingFields,
            'leaveRenewal' => $canManageLeave ? (new LeaveRenewalPresenter(db_connect()))->prepare($org, $scope, $trackedLeaveTypes) : null,
            'leaveSetupPath' => "organization/$id/leave/setup",
        ];
        return $this->page($data);
    }

    public function save(int $id)
    {
        return $this->saveSection($id, 'settings', ModuleActionAccess::permissions('settings', 'update'));
    }

    protected function saveFeature(Administration $admin, int $actor, array $org, array $scope, array $permissions, string $section): string
    {
        return $this->saveOrganizationSettings($admin, $actor, (int) $scope['company_id']);
    }

    private function saveOrganizationSettings(Administration $admin, int $actor, int $id): string
    {
        $values = ['timezone' => $this->timezone()];
        $prefix = $this->request->getPost('employee_number_prefix');
        if ($prefix !== null) {
            $values['employee_number_prefix'] = EmployeeNumber::prefix($prefix);
        }
        $hours = $this->request->getPost('default_contracted_hours');
        if ($hours !== null) {
            $values['default_contracted_hours_hundredths'] = ContractedHours::parse($hours);
        }
        $hoursOptions = $this->request->getPost('contracted_hours_options');
        if ($hoursOptions !== null) {
            $values['contracted_hours_options'] = json_encode(ContractedHours::parseOptions($hoursOptions), JSON_THROW_ON_ERROR);
        }
        $employmentTypes = $this->request->getPost('employment_type_options');
        if ($employmentTypes !== null) {
            $values['employment_type_options'] = json_encode(EmploymentTypes::parse($employmentTypes), JSON_THROW_ON_ERROR);
        }
        $admin->saveOrganization($actor, 'company', $id, $values);
        return 'Settings saved.';
    }

}

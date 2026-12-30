<?php

namespace App\Modules\Organizations\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Employees\Services\EmployeeOnboardingProfile;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\CatalogPresenter;
use CodeIgniter\Exceptions\PageNotFoundException;
use DomainException;

final class MastersController extends OrganizationController
{
    private const NAVIGATION = [
        'department' => 'departments', 'designation' => 'designations', 'shift' => 'shifts',
        'weekly_off' => 'weekly-off', 'attendance' => 'attendance-policies', 'leave' => 'leave-policies', 'document' => 'document-categories',
    ];

    public function index(int $id, ?string $page = null)
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeAction($id, 'masters', 'view');
        } catch (DomainException) {
            return $this->denied();
        }

        $section = 'masters';
        $kinds = ['department' => 'Department', 'designation' => 'Designation', 'document' => 'Document category'] + EmployeeOnboardingProfile::ASSIGNMENTS;
        $kind = $this->request->getGet('kind');
        if ($page !== null) {
            $kind = array_flip(self::NAVIGATION)[$page] ?? throw PageNotFoundException::forPageNotFound();
        }
        $selected = is_string($kind) && isset($kinds[$kind]) ? $kind : null;
        $navigationKey = $selected === null ? 'masters' : self::NAVIGATION[$selected];
        $kinds = $selected !== null ? [$selected => $kinds[$selected]] : $kinds;
        $search = CatalogPresenter::search($this->request->getGet('q'));
        $filterPath = "organization/$id/masters" . ($selected === null ? '' : '/' . self::NAVIGATION[$selected]);
        $records = new OrganizationReadModel(db_connect());
        $sections = (new CatalogPresenter())->prepare($records->catalog($scope, $selected), $kinds, $search);
        $canCreate = ModuleActionAccess::allows($permissions, 'masters', 'create');
        $canUpdate = ModuleActionAccess::allows($permissions, 'masters', 'update');
        $companyAccess = \App\Modules\Access\Services\AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
        if ($canUpdate && array_diff(['leave', 'leave_manage'], $companyAccess) === []) {
            foreach ($sections as $index => $panel) {
                if ($panel['kind'] === 'leave') {
                    foreach ($panel['rows'] as $offset => $row) {
                        $sections[$index]['rows'][$offset]['actions'][] = [
                            'label' => 'Configure leave rules', 'icon' => 'calendar',
                            'href' => site_url("organization/$id/leave/policies") . '?policy=' . (int) $row['item']['id'],
                        ];
                    }
                }
            }
        }
        if (! $canUpdate) {
            foreach ($sections as &$panel) {
                $panel['readOnly'] = true;
                $panel['directoryRows'] = $panel['rows'];
                $panel['rows'] = [];
            }
            unset($panel);
        }
        $data = compact('org', 'section', 'permissions', 'navigationKey', 'sections', 'search', 'filterPath', 'canCreate') + ['viewKind' => $selected];
        if ($selected !== null && $canCreate) {
            $data['primaryRecordAction'] = $sections[0]['addAction'];
        }
        return $this->page($data);
    }

    protected function sectionLocation(int $id, string $section): string
    {
        $kind = $this->input('view_kind');
        $url = parent::sectionLocation($id, $section);
        if (isset(self::NAVIGATION[$kind])) {
            $url .= '/' . self::NAVIGATION[$kind];
        }
        $search = CatalogPresenter::search($this->request->getPost('return_q'));
        return $search === '' ? $url : $url . '?' . http_build_query(['q' => $search]);
    }

    public function save(int $id)
    {
        try {
            $action = $this->number('id') === null ? 'create' : 'update';
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->saveSection($id, 'masters', ModuleActionAccess::permissions('masters', $action));
    }

    protected function saveFeature(Administration $admin, int $actor, array $org, array $scope, array $permissions, string $section): string
    {
        return $this->catalog($admin, $actor, $scope, $section);
    }

}

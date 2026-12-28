<?php

namespace App\Modules\Organizations\Controllers;

use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\CatalogPresenter;
use App\Modules\Organizations\Services\RoleDirectoryPresenter;
use DomainException;

final class RolesController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->authorize($id, 'roles');
        } catch (DomainException) {
            return $this->denied();
        }

        $section = 'roles';
        $search = CatalogPresenter::search($this->request->getGet('q'));
        $filterPath = "organization/$id/roles";
        $records = new OrganizationReadModel(db_connect());
        $sections = (new RoleDirectoryPresenter())->prepare($records->catalog($scope, 'role'), $search);
        $data = compact('org', 'section', 'permissions', 'sections', 'search', 'filterPath') + [
            'primaryRecordAction' => $sections[0]['addAction'],
            'viewKind' => null,
        ];
        return $this->page($data);
    }

    protected function sectionLocation(int $id, string $section): string
    {
        $url = parent::sectionLocation($id, $section);
        $search = CatalogPresenter::search($this->request->getPost('return_q'));
        return $search === '' ? $url : $url . '?' . http_build_query(['q' => $search]);
    }

    public function save(int $id)
    {
        return $this->saveSection($id, 'roles');
    }

    protected function saveFeature(Administration $admin, int $actor, array $org, array $scope, array $permissions, string $section): string
    {
        return $this->catalog($admin, $actor, $scope, $section);
    }

}

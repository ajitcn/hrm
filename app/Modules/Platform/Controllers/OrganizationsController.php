<?php

namespace App\Modules\Platform\Controllers;

use App\Controllers\BaseController;
use App\Modules\Platform\Models\PlatformReadModel;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeZone;
use DomainException;

final class OrganizationsController extends PlatformController
{
    public function organization()
    {
        $model = new PlatformReadModel(db_connect());
        $data = $model->organization(
            $this->request->getGet('kind'),
            $this->positive($this->request->getGet('id')),
        );
        foreach ($data['companies'] as &$company) {
            $statusAction = $company['archived_at'] === null ? 'archive' : 'restore';
            $statusLabel = ucfirst($statusAction);
            $company['statusAction'] = $statusAction;
            $company['statusLabel'] = $statusLabel;
            $company['statusEditor'] = 'organization-status-' . $company['id'];
            $company['actions'] = [
                ['label' => 'Edit', 'icon' => 'edit', 'ariaLabel' => 'Edit ' . $company['name'],
                    'href' => site_url('admin/organization') . '?' . http_build_query(['kind' => 'company', 'id' => $company['id']]) . '#company-form'],
                ['label' => $statusLabel, 'icon' => $statusAction, 'ariaLabel' => $statusLabel . ' ' . $company['name'],
                    'href' => '#' . $company['statusEditor'], 'editor' => true],
            ];
        }
        unset($company);
        return $this->page('organization', $data);
    }

    public function tenants()
    {
        return $this->page('tenants', ['tenants' => (new PlatformReadModel(db_connect()))->tenants()]);
    }

    public function save(string $kind)
    {
        $destination = $kind === 'tenant' ? 'admin/tenants' : 'admin/organization';
        return $this->change($destination, function (Administration $admin) use ($kind): string {
            $id = $this->positive($this->request->getPost('id'));
            $name = trim($this->input('name'));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new DomainException('Enter a name up to 120 characters.');
            }
            $values = ['name' => $name];

            if ($kind !== 'tenant') {
                $zone = trim($this->input('timezone'));
                if (! in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
                    throw new DomainException('Enter a valid time zone, such as Asia/Kolkata.');
                }
                $values['timezone'] = $zone;
            }
            if ($kind === 'company') {
                $values['tenant_id'] = $this->positive($this->request->getPost('tenant_id'));
                $values['country'] = strtoupper(trim($this->input('country')));
                $values['currency'] = strtoupper(trim($this->input('currency')));
                if (! preg_match('/^[A-Z]{2}$/D', $values['country']) || ! preg_match('/^[A-Z]{3}$/D', $values['currency'])
                    || ($id === null && $values['tenant_id'] === null)) {
                    throw new DomainException('Select a tenant and enter a two-letter country and three-letter currency code.');
                }
            }

            $admin->saveOrganization((int) auth()->id(), $kind, $id, $values);
            return ucfirst($kind) . ' saved.';
        });
    }

    public function archive(string $kind, int $id)
    {
        return $this->change('admin/organization', function (Administration $admin) use ($kind, $id): string {
            $restore = $this->input('action') === 'restore';
            $admin->saveOrganization((int) auth()->id(), $kind, $id, ['archived_at' => $restore ? null : Administration::now()]);
            return ucfirst($kind) . ($restore ? ' restored.' : ' archived.');
        });
    }

}

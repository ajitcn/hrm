<?php

namespace App\Modules\Platform\Filters;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Platform\Services\TenantEntitlements;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class PlanModule implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $actor = (int) auth()->id();
        if (! $request instanceof IncomingRequest || $actor === 0) {
            return null;
        }
        $entitlements = new TenantEntitlements(db_connect());
        if (! $entitlements->ready()) {
            return null;
        }
        $path = trim($request->getUri()->getRoutePath(), '/');
        if (preg_match('~\Aorganization/([0-9]+)/~', $path, $matches) === 1) {
            $organizations = array_column(AdminAccess::organizations($actor), null, 'id');
            $tenant = $organizations[(int) $matches[1]]['tenant_id'] ?? null;
        } else {
            $tenant = (new EmployeeModel())->activeForAccount($actor)['tenant_id'] ?? null;
        }
        // Source controllers still authenticate the individual role, branch and record.
        if ($tenant !== null && ! in_array($arguments[0] ?? '', $entitlements->availableModules((int) $tenant), true)) {
            return service('response')->setStatusCode(403)->setHeader('Cache-Control', 'private, no-store')
                ->setBody('This module is unavailable on the current tenant plan.');
        }
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}

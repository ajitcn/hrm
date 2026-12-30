<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('admin', ['filter' => ['session', 'platform']], static function (RouteCollection $routes): void {
    $routes->get('/', '\App\Modules\Platform\Controllers\DashboardController::overview');
    $routes->get('organization', '\App\Modules\Platform\Controllers\OrganizationsController::organization');
    $routes->get('tenants', '\App\Modules\Platform\Controllers\OrganizationsController::tenants');
    $routes->post('organization/(tenant|company)', '\App\Modules\Platform\Controllers\OrganizationsController::save/$1');
    $routes->post('organization/(company)/(:num)/archive', '\App\Modules\Platform\Controllers\OrganizationsController::archive/$1/$2');
    $routes->get('access', '\App\Modules\Platform\Controllers\AdministratorsController::access');
    $routes->post('access/invite', '\App\Modules\Platform\Controllers\AdministratorsController::invite');
    $routes->post('access/(invite|grant)/(:num)/revoke', '\App\Modules\Platform\Controllers\AdministratorsController::revoke/$1/$2');
    $routes->get('audit', '\App\Modules\Platform\Controllers\AuditController::audit');
    $routes->get('delivery', '\App\Modules\Platform\Controllers\TenantDeliveryController::index');
    $routes->get('delivery/smtp', '\App\Modules\Platform\Controllers\SmtpController::index');
    $routes->post('delivery/smtp', '\App\Modules\Platform\Controllers\SmtpController::save');
    $routes->post('delivery/smtp/test', '\App\Modules\Platform\Controllers\SmtpController::test');
    $routes->post('delivery/(:num)', '\App\Modules\Platform\Controllers\TenantDeliveryController::save/$1');
    $routes->post('delivery/(:num)/stripe', '\App\Modules\Platform\Controllers\TenantDeliveryController::linkStripe/$1');
});

$routes->post('billing/webhooks/stripe', '\App\Modules\Platform\Controllers\StripeWebhookController::receive');

<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('', ['filter' => 'session', 'namespace' => 'App\Modules\Leave\Controllers'], static function (RouteCollection $routes): void {
    $routes->get('my-leave', 'MyLeaveController::index');
    $routes->post('my-leave', 'MyLeaveController::save');
    $routes->get('my-floating-holidays', 'FloatingHolidaysController::index');
    $routes->post('my-floating-holidays/(:num)/choose', 'FloatingHolidaysController::choose/$1');
    $routes->post('my-floating-holidays/(:num)/withdraw', 'FloatingHolidaysController::withdraw/$1');
    $routes->get('organization/(:num)/leave/floating-holidays', 'FloatingHolidaysController::index/$1');
    $routes->post('organization/(:num)/leave/floating-holidays', 'FloatingHolidaysController::publish/$1');
    $routes->post('organization/(:num)/leave/floating-holidays/(:num)/archive', 'FloatingHolidaysController::archive/$1/$2');
    $routes->get('organization/(:num)/leave', 'LeaveInboxController::index/$1');
    $routes->post('organization/(:num)/leave', 'LeaveInboxController::decide/$1');
    $routes->post('organization/(:num)/employees/(:num)/request-leave', 'LeaveInboxController::forEmployee/$1/$2');
    $routes->get('organization/(:num)/leave/setup', 'LeaveSetupController::index/$1');
    $routes->get('organization/(:num)/leave/policies', 'LeavePolicyController::index/$1');
    $routes->post('organization/(:num)/leave/policies/(:num)', 'LeavePolicyController::save/$1/$2');
    $routes->post('organization/(:num)/leave/setup', 'LeaveSetupController::save/$1');
    $routes->get('organization/(:num)/leave/holidays', 'HolidaysController::index/$1');
    $routes->post('organization/(:num)/leave/holidays', 'HolidaysController::save/$1');
    $routes->get('organization/(:num)/leave/rules', 'LeaveRulesController::index/$1');
    $routes->post('organization/(:num)/leave/rules', 'LeaveRulesController::save/$1');
    $routes->get('organization/(:num)/leave/credits', 'LeaveCreditsController::index/$1');
    $routes->post('organization/(:num)/leave/credits', 'LeaveCreditsController::save/$1');
    $routes->get('organization/(:num)/leave/routing', 'LeaveRoutingController::index/$1');
    $routes->post('organization/(:num)/leave/routing', 'LeaveRoutingController::save/$1');
});

<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('organization', ['filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('/', '\App\Modules\Organizations\Controllers\Organization::index');
    $routes->get('(:num)/audit', '\App\Modules\Organizations\Controllers\AccessAuditController::index/$1');
    $routes->get('(:num)/overview', '\App\Modules\Organizations\Controllers\Organization::overview/$1');
    $routes->get('(:num)/branches', '\App\Modules\Organizations\Controllers\BranchesController::index/$1');
    $routes->get('(:num)/branches/new', '\App\Modules\Organizations\Controllers\BranchesController::create/$1');
    $routes->get('(:num)/users', '\App\Modules\Organizations\Controllers\UsersController::index/$1');
    $routes->get('(:num)/masters', '\App\Modules\Organizations\Controllers\MastersController::index/$1');
    $routes->get('(:num)/masters/(:segment)', '\App\Modules\Organizations\Controllers\MastersController::index/$1/$2');
    $routes->get('(:num)/roles', '\App\Modules\Organizations\Controllers\RolesController::index/$1');
    $routes->get('(:num)/settings', '\App\Modules\Organizations\Controllers\SettingsController::index/$1');
    $routes->get('(:num)/settings/defaults', '\App\Modules\Organizations\Controllers\PolicyDefaultsController::index/$1');
    $routes->get('(:num)/settings/defaults/(work|leave)', '\App\Modules\Organizations\Controllers\PolicyDefaultsController::index/$1/$2');
    $routes->post('(:num)/branches', '\App\Modules\Organizations\Controllers\BranchesController::save/$1');
    $routes->post('(:num)/users', '\App\Modules\Organizations\Controllers\UsersController::save/$1');
    $routes->post('(:num)/masters', '\App\Modules\Organizations\Controllers\MastersController::save/$1');
    $routes->post('(:num)/roles', '\App\Modules\Organizations\Controllers\RolesController::save/$1');
    $routes->post('(:num)/settings', '\App\Modules\Organizations\Controllers\SettingsController::save/$1');
    $routes->post('(:num)/settings/defaults', '\App\Modules\Organizations\Controllers\PolicyDefaultsController::save/$1');
    $routes->post('(:num)/settings/defaults/(work|leave)', '\App\Modules\Organizations\Controllers\PolicyDefaultsController::save/$1/$2');
});

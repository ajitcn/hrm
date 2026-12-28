<?php

use CodeIgniter\Router\RouteCollection;

$routes->group('', ['namespace' => 'App\Modules\Duties\Controllers', 'filter' => ['session', 'plan-module:duties']], static function (RouteCollection $routes): void {
    $routes->get('my-duties', 'FieldDutyController::index');
    $routes->post('my-duties', 'FieldDutyController::submit');
    $routes->get('my-duties/(:num)', 'FieldDutyController::detail/$1');
    $routes->post('my-duties/(:num)', 'FieldDutyController::change/$1');
    $routes->get('organization/(:num)/duties', 'FieldDutyController::index/$1');
    $routes->post('organization/(:num)/duties', 'FieldDutyController::submit/$1');
    $routes->get('organization/(:num)/duties/(:num)', 'FieldDutyController::duty/$1/$2');
    $routes->post('organization/(:num)/duties/(:num)', 'FieldDutyController::teamChange/$1/$2');
});

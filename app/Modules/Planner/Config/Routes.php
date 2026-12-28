<?php

use CodeIgniter\Router\RouteCollection;

$routes->group('', ['namespace' => 'App\Modules\Planner\Controllers', 'filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('organization/(:num)/planner/roster', 'ShiftRosterController::index/$1');
    $routes->post('organization/(:num)/planner/roster', 'ShiftRosterController::assign/$1');
});

/** @var RouteCollection $routes */
$routes->get('organization/(:num)/planner', '\App\Modules\Planner\Controllers\PlannerController::index/$1', ['filter' => 'session']);

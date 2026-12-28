<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('', ['namespace' => 'App\Modules\Work\Controllers', 'filter' => ['session', 'plan-module:work']], static function (RouteCollection $routes): void {
    $routes->get('my-tasks', 'MyTasksController::index');
    $routes->get('my-tasks/(:num)', 'MyTasksController::detail/$1');
    $routes->post('my-tasks/(:num)', 'MyTasksController::update/$1');
    $routes->get('my-timesheets', 'MyTimesheetsController::index');
    $routes->post('my-timesheets', 'MyTimesheetsController::submit');
    $routes->post('my-timesheets/(:num)/withdraw', 'MyTimesheetsController::withdraw/$1');
    $routes->get('organization/(:num)/timesheets', 'TeamTimesheetsController::index/$1');
    $routes->post('organization/(:num)/timesheets/(:num)/decision', 'TeamTimesheetsController::review/$1/$2');
    $routes->get('organization/(:num)/tasks', 'TeamTasksController::index/$1');
    $routes->post('organization/(:num)/tasks', 'TeamTasksController::assign/$1');
    $routes->get('organization/(:num)/tasks/(:num)', 'TeamTasksController::detail/$1/$2');
    $routes->post('organization/(:num)/tasks/(:num)', 'TeamTasksController::edit/$1/$2');
    $routes->post('organization/(:num)/tasks/(:num)/decision', 'TeamTasksController::decide/$1/$2');
    $routes->get('organization/(:num)/projects', 'WorkProjectsController::index/$1');
    $routes->post('organization/(:num)/projects', 'WorkProjectsController::save/$1');
    $routes->post('organization/(:num)/projects/(:num)', 'WorkProjectsController::save/$1/$2');
});

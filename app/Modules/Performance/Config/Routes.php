<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('organization', ['namespace' => 'App\Modules\Performance\Controllers', 'filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('(:num)/performance', 'PerformanceDirectoryController::index/$1');
    $routes->get('(:num)/performance/employee', 'PerformanceDirectoryController::employee/$1');
    $routes->get('(:num)/employees/(:num)/performance', 'EmployeePerformanceController::index/$1/$2');
    $routes->post('(:num)/employees/(:num)/performance', 'EmployeePerformanceController::submit/$1/$2');
    $routes->post('(:num)/employees/(:num)/performance/(:num)/decision', 'EmployeePerformanceController::decide/$1/$2/$3');
});

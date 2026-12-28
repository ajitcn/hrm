<?php

use CodeIgniter\Router\RouteCollection;

$routes->group('', ['namespace' => 'App\Modules\Expenses\Controllers', 'filter' => ['session', 'plan-module:expenses']], static function (RouteCollection $routes): void {
    $routes->get('my-expenses', 'ExpenseClaimsController::index');
    $routes->post('my-expenses', 'ExpenseClaimsController::create');
    $routes->get('my-expenses/(:num)', 'ExpenseClaimsController::detail/$1');
    $routes->post('my-expenses/(:num)', 'ExpenseClaimsController::change/$1');
    $routes->get('my-expenses/(:num)/items/(:num)/receipt', 'ExpenseClaimsController::receipt/$1/$2');
    $routes->get('organization/(:num)/expenses', 'ExpenseClaimsController::index/$1');
    $routes->get('organization/(:num)/expenses/(:num)', 'ExpenseClaimsController::teamDetail/$1/$2');
    $routes->post('organization/(:num)/expenses/(:num)', 'ExpenseClaimsController::teamChange/$1/$2');
    $routes->get('organization/(:num)/expenses/(:num)/items/(:num)/receipt', 'ExpenseClaimsController::teamReceipt/$1/$2/$3');
});

<?php

/** @var \CodeIgniter\Router\RouteCollection $routes */
$routes->get('organization/(:num)/reports', '\App\Modules\Reports\Controllers\OperationsReportController::index/$1', ['filter' => 'session']);

<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('', ['namespace' => 'App\Modules\Approvals\Controllers', 'filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('organization/(:num)/approvals', 'ApprovalInboxController::index/$1');
    $routes->post('organization/(:num)/approvals', 'ApprovalInboxController::decide/$1');
    $routes->get('my-requests', 'MyRequestsController::index');
});

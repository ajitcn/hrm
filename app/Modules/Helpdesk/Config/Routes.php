<?php

use CodeIgniter\Router\RouteCollection;

$routes->group('', ['namespace' => 'App\Modules\Helpdesk\Controllers', 'filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('my-helpdesk', 'HelpdeskController::index');
    $routes->post('my-helpdesk', 'HelpdeskController::open');
    $routes->get('my-helpdesk/(:num)', 'HelpdeskController::detail/$1');
    $routes->post('my-helpdesk/(:num)', 'HelpdeskController::reply/$1');
    $routes->get('organization/(:num)/helpdesk', 'HelpdeskController::index/$1');
    $routes->get('organization/(:num)/helpdesk/(:num)', 'HelpdeskController::teamDetail/$1/$2');
    $routes->post('organization/(:num)/helpdesk/(:num)', 'HelpdeskController::teamReply/$1/$2');
});

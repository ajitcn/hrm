<?php

use CodeIgniter\Router\RouteCollection;

$routes->group('', ['namespace' => 'App\Modules\Communications\Controllers', 'filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('my-notifications', 'MyNotificationsController::index');
    $routes->post('my-notifications/delivery', 'MyNotificationsController::delivery');
    $routes->post('my-notifications/(:num)/read', 'MyNotificationsController::read/$1');
    $routes->get('my-recognition', 'EmployeeRecognitionController::index');
    $routes->post('my-recognition/preferences', 'EmployeeRecognitionController::preferences');
    $routes->post('my-recognition/send', 'EmployeeRecognitionController::send');
    $routes->get('organization/(:num)/announcements', 'AnnouncementsController::index/$1');
    $routes->post('organization/(:num)/announcements', 'AnnouncementsController::publish/$1');
    $routes->post('organization/(:num)/announcements/(:num)/archive', 'AnnouncementsController::archive/$1/$2');
    $routes->get('organization/(:num)/announcements/(:num)/acknowledgments', 'AnnouncementsController::receipts/$1/$2');
});

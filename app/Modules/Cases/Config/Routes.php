<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('', ['namespace' => 'App\Modules\Cases\Controllers', 'filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('my-cases', 'MyCasesController::index');
    $routes->post('my-cases', 'MyCasesController::submit');
    $routes->get('my-cases/(:num)', 'MyCasesController::detail/$1');
    $routes->post('my-cases/(:num)', 'MyCasesController::respond/$1');
    $routes->post('my-cases/(:num)/evidence', 'CaseEvidenceController::uploadMine/$1');
    $routes->get('my-cases/(:num)/evidence/(:num)', 'CaseEvidenceController::downloadMine/$1/$2');
    $routes->get('organization/(:num)/cases', 'CaseReviewController::index/$1');
    $routes->get('organization/(:num)/cases/(:num)', 'CaseReviewController::detail/$1/$2');
    $routes->post('organization/(:num)/cases/(:num)', 'CaseReviewController::save/$1/$2');
    $routes->get('organization/(:num)/cases/(:num)/routing', 'CaseRoutingController::index/$1/$2');
    $routes->post('organization/(:num)/cases/(:num)/routing', 'CaseRoutingController::save/$1/$2');
    $routes->post('organization/(:num)/cases/(:num)/evidence', 'CaseEvidenceController::uploadForReview/$1/$2');
    $routes->get('organization/(:num)/cases/(:num)/evidence/(:num)', 'CaseEvidenceController::downloadForReview/$1/$2/$3');
});

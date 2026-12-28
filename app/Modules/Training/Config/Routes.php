<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->group('', ['namespace' => 'App\Modules\Training\Controllers', 'filter' => ['session', 'plan-module:training']], static function (RouteCollection $routes): void {
    $routes->get('organization/(:num)/training', 'TrainingAssignmentsController::index/$1');
    $routes->post('organization/(:num)/training', 'TrainingAssignmentsController::assign/$1');
    $routes->get('organization/(:num)/training/courses', 'TrainingCoursesController::index/$1');
    $routes->post('organization/(:num)/training/courses', 'TrainingCoursesController::save/$1');
    $routes->get('organization/(:num)/employees/(:num)/training', 'TrainingAssignmentsController::index/$1/$2');
    $routes->post('organization/(:num)/employees/(:num)/training', 'TrainingAssignmentsController::assign/$1/$2');
    $routes->post('organization/(:num)/employees/(:num)/training/(:num)', 'TrainingAssignmentsController::change/$1/$2/$3');
    $routes->get('organization/(:num)/employees/(:num)/training/(:num)/evidence', 'TrainingEvidenceController::employee/$1/$2/$3');
    $routes->get('my-training', 'MyTrainingController::index');
    $routes->get('my-training/(:num)/evidence', 'TrainingEvidenceController::mine/$1');
});

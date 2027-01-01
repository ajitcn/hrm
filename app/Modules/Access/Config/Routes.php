<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('login', '\App\Modules\Access\Controllers\SignIn::loginView', ['as' => 'login']);
$routes->post('login', '\App\Modules\Access\Controllers\SignIn::loginAction', ['filter' => 'auth-rate:login']);
$routes->get('forgot-password', '\App\Modules\Access\Controllers\PasswordRecoveryController::index');
$routes->post('forgot-password', '\App\Modules\Access\Controllers\PasswordRecoveryController::send', ['filter' => 'auth-rate:recover']);
$routes->get('reset-password', '\App\Modules\Access\Controllers\PasswordRecoveryController::reset');
$routes->post('reset-password', '\App\Modules\Access\Controllers\PasswordRecoveryController::complete', ['filter' => 'auth-rate:reset']);
$routes->post('logout', '\App\Modules\Access\Controllers\SignIn::logoutAction', ['filter' => 'session']);
$routes->get('account/email', '\App\Modules\Access\Controllers\EmailController::index', ['filter' => 'session']);
$routes->post('account/email', '\App\Modules\Access\Controllers\EmailController::update', ['filter' => ['session', 'auth-rate:email']]);
$routes->get('account/password', '\App\Modules\Access\Controllers\PasswordController::index', ['filter' => 'session']);
$routes->post('account/password', '\App\Modules\Access\Controllers\PasswordController::update', ['filter' => ['session', 'auth-rate:password']]);
$routes->get('invitation', '\App\Modules\Access\Controllers\InvitationController::invitation');
$routes->post('invitation', '\App\Modules\Access\Controllers\InvitationController::redeem', ['filter' => 'auth-rate:invite']);
$routes->get('workspace/branches', '\App\Modules\Access\Controllers\AssignedBranchesController::branches', ['filter' => 'session']);
$routes->post('workspace/language', '\App\Modules\Access\Controllers\WorkspaceLanguageController::save', ['filter' => 'session']);
$routes->get('workspace/branches/(:num)', '\App\Modules\Access\Controllers\AssignedBranchesController::branches/$1', ['filter' => 'session']);
$routes->get('auth/a/show', '\CodeIgniter\Shield\Controllers\ActionController::show', ['as' => 'auth-action-show', 'filter' => 'auth-rate:show']);
$routes->post('auth/a/handle', '\CodeIgniter\Shield\Controllers\ActionController::handle', ['as' => 'auth-action-handle', 'filter' => 'auth-rate:send']);
$routes->post('auth/a/verify', '\CodeIgniter\Shield\Controllers\ActionController::verify', ['as' => 'auth-action-verify', 'filter' => 'auth-rate:verify']);

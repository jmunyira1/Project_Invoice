<?php

use App\Controllers\Admin;
use App\Controllers\Clients;
use App\Controllers\Costs;
use App\Controllers\Dashboard;
use App\Controllers\Deliverables;
use App\Controllers\Documents;
use App\Controllers\Installments;
use App\Controllers\Payments;
use App\Controllers\Profile;
use App\Controllers\ProjectFiles;
use App\Controllers\Projects;
use App\Controllers\Settings;
use App\Controllers\Templates;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// ── Logging in: Shield's login, register and login-link pages ──────────────
service('auth')->routes($routes, ['except' => ['logout']]);
$routes->post('logout', '\CodeIgniter\Shield\Controllers\LoginController::logoutAction', ['as' => 'logout', 'filter' => 'session']);

// ── The app: logged in, and part of an organisation ────────────────────────
$routes->group('', ['filter' => ['session', 'tenant']], static function (RouteCollection $routes): void {
    $routes->get('/', [Dashboard::class, 'index'], ['as' => 'dashboard']);

    // One's own account
    $routes->get('profile', [Profile::class, 'edit'], ['as' => 'profile.edit']);
    $routes->patch('profile', [Profile::class, 'update'], ['as' => 'profile.update']);
    $routes->delete('profile', [Profile::class, 'destroy'], ['as' => 'profile.destroy']);
    $routes->put('password', [Profile::class, 'updatePassword'], ['as' => 'password.update']);

    // Clients
    $routes->get('clients', [Clients::class, 'index'], ['as' => 'clients.index']);
    $routes->get('clients/create', [Clients::class, 'create'], ['as' => 'clients.create']);
    $routes->post('clients', [Clients::class, 'store'], ['as' => 'clients.store']);
    $routes->get('clients/(:num)', [Clients::class, 'show'], ['as' => 'clients.show']);
    $routes->get('clients/(:num)/edit', [Clients::class, 'edit'], ['as' => 'clients.edit']);
    $routes->patch('clients/(:num)', [Clients::class, 'update'], ['as' => 'clients.update']);
    $routes->delete('clients/(:num)', [Clients::class, 'destroy'], ['as' => 'clients.destroy']);

    // Projects
    $routes->get('projects', [Projects::class, 'index'], ['as' => 'projects.index']);
    $routes->get('projects/create', [Projects::class, 'create'], ['as' => 'projects.create']);
    $routes->post('projects', [Projects::class, 'store'], ['as' => 'projects.store']);
    $routes->get('projects/(:num)', [Projects::class, 'show'], ['as' => 'projects.show']);
    $routes->get('projects/(:num)/edit', [Projects::class, 'edit'], ['as' => 'projects.edit']);
    $routes->patch('projects/(:num)', [Projects::class, 'update'], ['as' => 'projects.update']);
    $routes->delete('projects/(:num)', [Projects::class, 'destroy'], ['as' => 'projects.destroy']);
    $routes->patch('projects/(:num)/status', [Projects::class, 'updateStatus'], ['as' => 'projects.status']);

    // The cards on a project's page
    $routes->post('projects/(:num)/deliverables', [Deliverables::class, 'store'], ['as' => 'projects.deliverables.store']);
    $routes->patch('projects/(:num)/deliverables/(:num)', [Deliverables::class, 'update'], ['as' => 'projects.deliverables.update']);
    $routes->delete('projects/(:num)/deliverables/(:num)', [Deliverables::class, 'destroy'], ['as' => 'projects.deliverables.destroy']);

    $routes->post('projects/(:num)/costs', [Costs::class, 'store'], ['as' => 'projects.costs.store']);
    $routes->patch('projects/(:num)/costs/(:num)', [Costs::class, 'update'], ['as' => 'projects.costs.update']);
    $routes->delete('projects/(:num)/costs/(:num)', [Costs::class, 'destroy'], ['as' => 'projects.costs.destroy']);

    $routes->post('projects/(:num)/installments', [Installments::class, 'store'], ['as' => 'projects.installments.store']);
    $routes->patch('projects/(:num)/installments/(:num)', [Installments::class, 'update'], ['as' => 'projects.installments.update']);
    $routes->delete('projects/(:num)/installments/(:num)', [Installments::class, 'destroy'], ['as' => 'projects.installments.destroy']);

    $routes->post('projects/(:num)/files', [ProjectFiles::class, 'store'], ['as' => 'projects.files.store']);
    $routes->get('projects/(:num)/files/(:num)/download', [ProjectFiles::class, 'download'], ['as' => 'projects.files.download']);
    $routes->delete('projects/(:num)/files/(:num)', [ProjectFiles::class, 'destroy'], ['as' => 'projects.files.destroy']);

    // Documents
    $routes->get('documents', [Documents::class, 'index'], ['as' => 'documents.index']);
    $routes->get('documents/create', [Documents::class, 'create'], ['as' => 'documents.create']);
    $routes->post('documents', [Documents::class, 'store'], ['as' => 'documents.store']);
    $routes->get('documents/(:num)', [Documents::class, 'show'], ['as' => 'documents.show']);
    $routes->delete('documents/(:num)', [Documents::class, 'destroy'], ['as' => 'documents.destroy']);
    $routes->patch('documents/(:num)/sent', [Documents::class, 'markSent'], ['as' => 'documents.markSent']);
    $routes->get('documents/(:num)/pdf', [Documents::class, 'pdf'], ['as' => 'documents.pdf']);

    // Payments
    $routes->get('payments', [Payments::class, 'index'], ['as' => 'payments.index']);
    $routes->get('payments/create', [Payments::class, 'create'], ['as' => 'payments.create']);
    $routes->post('payments', [Payments::class, 'store'], ['as' => 'payments.store']);
    $routes->delete('payments/(:num)', [Payments::class, 'destroy'], ['as' => 'payments.destroy']);

    // PDF templates
    $routes->get('templates', [Templates::class, 'index'], ['as' => 'templates.index']);
    $routes->get('templates/(:num)/preview', [Templates::class, 'preview'], ['as' => 'templates.preview']);

    // Settings: everyone sees them and changes their own account
    $routes->get('settings', [Settings::class, 'index'], ['as' => 'settings.index']);
    $routes->patch('settings/profile', [Settings::class, 'updateProfile'], ['as' => 'settings.profile.update']);
    $routes->patch('settings/password', [Settings::class, 'updatePassword'], ['as' => 'settings.password.update']);
});

// ── Only for the organisation's owners ─────────────────────────────────────
$routes->group('', ['filter' => ['session', 'tenant', 'role:owner']], static function (RouteCollection $routes): void {
    $routes->post('templates/(:num)/default', [Templates::class, 'setDefault'], ['as' => 'templates.setDefault']);

    $routes->patch('settings/organisation', [Settings::class, 'updateOrganisation'], ['as' => 'settings.organisation.update']);
    $routes->post('settings/logo', [Settings::class, 'uploadLogo'], ['as' => 'settings.logo.upload']);
    $routes->delete('settings/logo', [Settings::class, 'removeLogo'], ['as' => 'settings.logo.remove']);

    $routes->post('settings/team', [Settings::class, 'inviteMember'], ['as' => 'settings.team.invite']);
    $routes->patch('settings/team/(:num)/role', [Settings::class, 'updateMemberRole'], ['as' => 'settings.team.role']);
    $routes->delete('settings/team/(:num)', [Settings::class, 'removeMember'], ['as' => 'settings.team.remove']);
});

// ── Super admins ───────────────────────────────────────────────────────────
$routes->get('admin', [Admin::class, 'index'], ['as' => 'admin.dashboard', 'filter' => ['session', 'superadmin']]);

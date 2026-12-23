<?php

use App\Controllers\AccountMoves;
use App\Controllers\Accounts;
use App\Controllers\Admin;
use App\Controllers\Clients;
use App\Controllers\Dashboard;
use App\Controllers\Deliverables;
use App\Controllers\Documents;
use App\Controllers\DocumentSending;
use App\Controllers\ExpenseCategories;
use App\Controllers\Expenses;
use App\Controllers\Installments;
use App\Controllers\Items;
use App\Controllers\Payments;
use App\Controllers\Profile;
use App\Controllers\ProjectFiles;
use App\Controllers\Projects;
use App\Controllers\RepeatExpenses;
use App\Controllers\Reports;
use App\Controllers\Settings;
use App\Controllers\Share;
use App\Controllers\Subscriptions;
use App\Controllers\Suppliers;
use App\Controllers\Templates;
use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// ── Logging in: Shield's login, register and login-link pages ──────────────
service('auth')->routes($routes, ['except' => ['logout']]);
$routes->post('logout', '\CodeIgniter\Shield\Controllers\LoginController::logoutAction', ['as' => 'logout', 'filter' => 'session']);

// ── A document as its client sees it: no login, the code gives access ──────
$routes->get('d/([0-9a-f]{32})', [Share::class, 'show'], ['as' => 'share.show']);
$routes->get('d/([0-9a-f]{32})/pdf', [Share::class, 'pdf'], ['as' => 'share.pdf']);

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
    $routes->get('clients/(:num)/statement', [Clients::class, 'statement'], ['as' => 'clients.statement']);
    $routes->get('clients/(:num)/statement/pdf', [Clients::class, 'statementPdf'], ['as' => 'clients.statement.pdf']);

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

    $routes->post('projects/(:num)/installments', [Installments::class, 'store'], ['as' => 'projects.installments.store']);
    $routes->patch('projects/(:num)/installments/(:num)', [Installments::class, 'update'], ['as' => 'projects.installments.update']);
    $routes->delete('projects/(:num)/installments/(:num)', [Installments::class, 'destroy'], ['as' => 'projects.installments.destroy']);

    $routes->post('projects/(:num)/files', [ProjectFiles::class, 'store'], ['as' => 'projects.files.store']);
    $routes->get('projects/(:num)/files/(:num)/download', [ProjectFiles::class, 'download'], ['as' => 'projects.files.download']);
    $routes->delete('projects/(:num)/files/(:num)', [ProjectFiles::class, 'destroy'], ['as' => 'projects.files.destroy']);

    // Documents: a draft can be changed, a sent one can only be cancelled
    $routes->get('documents', [Documents::class, 'index'], ['as' => 'documents.index']);
    $routes->get('documents/create', [Documents::class, 'create'], ['as' => 'documents.create']);
    $routes->get('projects/(:num)/documents/choose', [Documents::class, 'chooseForProject'], ['as' => 'projects.documents.choose']);
    $routes->post('documents', [Documents::class, 'store'], ['as' => 'documents.store']);
    $routes->get('documents/(:num)', [Documents::class, 'show'], ['as' => 'documents.show']);
    $routes->get('documents/(:num)/edit', [Documents::class, 'edit'], ['as' => 'documents.edit']);
    $routes->patch('documents/(:num)', [Documents::class, 'update'], ['as' => 'documents.update']);
    $routes->delete('documents/(:num)', [Documents::class, 'destroy'], ['as' => 'documents.destroy']);
    $routes->get('documents/(:num)/pdf', [Documents::class, 'pdf'], ['as' => 'documents.pdf']);
    $routes->get('documents/(:num)/cancel', [Documents::class, 'cancel'], ['as' => 'documents.cancel']);
    $routes->post('documents/(:num)/cancel', [Documents::class, 'saveCancel'], ['as' => 'documents.cancel.save']);
    $routes->post('documents/(:num)/copy', [Documents::class, 'copy'], ['as' => 'documents.copy']);
    $routes->post('documents/(:num)/answer', [Documents::class, 'answer'], ['as' => 'documents.answer']);
    $routes->post('documents/(:num)/use-credit', [Documents::class, 'useCredit'], ['as' => 'documents.useCredit']);
    $routes->get('documents/(:num)/etims', [Documents::class, 'etims'], ['as' => 'documents.etims']);
    $routes->post('documents/(:num)/etims', [Documents::class, 'saveEtims'], ['as' => 'documents.etims.save']);

    $routes->post('documents/(:num)/sent', [DocumentSending::class, 'markSent'], ['as' => 'documents.markSent']);
    $routes->post('documents/(:num)/draft', [DocumentSending::class, 'backToDraft'], ['as' => 'documents.backToDraft']);
    $routes->post('documents/(:num)/whatsapp', [DocumentSending::class, 'whatsapp'], ['as' => 'documents.whatsapp']);
    $routes->get('documents/(:num)/email', [DocumentSending::class, 'email'], ['as' => 'documents.email']);
    $routes->post('documents/(:num)/email', [DocumentSending::class, 'sendEmail'], ['as' => 'documents.email.send']);
    $routes->post('documents/(:num)/link', [DocumentSending::class, 'newLink'], ['as' => 'documents.newLink']);

    // Products and services, and services that are invoiced every month or year
    $routes->get('items', [Items::class, 'index'], ['as' => 'items.index']);
    $routes->get('items/create', [Items::class, 'create'], ['as' => 'items.create']);
    $routes->post('items', [Items::class, 'store'], ['as' => 'items.store']);
    $routes->get('items/(:num)/edit', [Items::class, 'edit'], ['as' => 'items.edit']);
    $routes->patch('items/(:num)', [Items::class, 'update'], ['as' => 'items.update']);
    $routes->delete('items/(:num)', [Items::class, 'destroy'], ['as' => 'items.destroy']);

    $routes->get('subscriptions', [Subscriptions::class, 'index'], ['as' => 'subscriptions.index']);
    $routes->get('subscriptions/create', [Subscriptions::class, 'create'], ['as' => 'subscriptions.create']);
    $routes->post('subscriptions', [Subscriptions::class, 'store'], ['as' => 'subscriptions.store']);
    $routes->get('subscriptions/(:num)/edit', [Subscriptions::class, 'edit'], ['as' => 'subscriptions.edit']);
    $routes->patch('subscriptions/(:num)', [Subscriptions::class, 'update'], ['as' => 'subscriptions.update']);
    $routes->patch('subscriptions/(:num)/status', [Subscriptions::class, 'status'], ['as' => 'subscriptions.status']);
    $routes->post('subscriptions/(:num)/invoice', [Subscriptions::class, 'invoice'], ['as' => 'subscriptions.invoice']);

    // Payments from clients
    $routes->get('payments', [Payments::class, 'index'], ['as' => 'payments.index']);
    $routes->get('payments/create', [Payments::class, 'create'], ['as' => 'payments.create']);
    $routes->post('payments', [Payments::class, 'store'], ['as' => 'payments.store']);
    $routes->get('payments/(:num)', [Payments::class, 'show'], ['as' => 'payments.show']);
    $routes->get('payments/(:num)/edit', [Payments::class, 'edit'], ['as' => 'payments.edit']);
    $routes->patch('payments/(:num)', [Payments::class, 'update'], ['as' => 'payments.update']);
    $routes->get('payments/(:num)/refund', [Payments::class, 'refund'], ['as' => 'payments.refund']);
    $routes->post('payments/(:num)/refund', [Payments::class, 'saveRefund'], ['as' => 'payments.refund.save']);
    $routes->get('payments/(:num)/cancel', [Payments::class, 'cancel'], ['as' => 'payments.cancel']);
    $routes->post('payments/(:num)/cancel', [Payments::class, 'saveCancel'], ['as' => 'payments.cancel.save']);
    $routes->post('payments/(:num)/receipt', [Payments::class, 'receipt'], ['as' => 'payments.receipt']);

    // Expenses, and who they are paid to
    $routes->get('expenses', [Expenses::class, 'index'], ['as' => 'expenses.index']);
    $routes->get('expenses/create', [Expenses::class, 'create'], ['as' => 'expenses.create']);
    $routes->post('expenses', [Expenses::class, 'store'], ['as' => 'expenses.store']);
    $routes->get('expenses/(:num)', [Expenses::class, 'show'], ['as' => 'expenses.show']);
    $routes->get('expenses/(:num)/edit', [Expenses::class, 'edit'], ['as' => 'expenses.edit']);
    $routes->patch('expenses/(:num)', [Expenses::class, 'update'], ['as' => 'expenses.update']);
    $routes->get('expenses/(:num)/pay', [Expenses::class, 'pay'], ['as' => 'expenses.pay']);
    $routes->post('expenses/(:num)/pay', [Expenses::class, 'savePay'], ['as' => 'expenses.pay.save']);
    $routes->get('expenses/(:num)/cancel', [Expenses::class, 'cancel'], ['as' => 'expenses.cancel']);
    $routes->post('expenses/(:num)/cancel', [Expenses::class, 'saveCancel'], ['as' => 'expenses.cancel.save']);
    $routes->get('expenses/(:num)/receipt', [Expenses::class, 'receipt'], ['as' => 'expenses.receipt']);
    $routes->get('expense-payments/(:num)/cancel', [Expenses::class, 'cancelPayment'], ['as' => 'expense-payments.cancel']);
    $routes->post('expense-payments/(:num)/cancel', [Expenses::class, 'saveCancelPayment'], ['as' => 'expense-payments.cancel.save']);

    $routes->get('expense-categories', [ExpenseCategories::class, 'index'], ['as' => 'expense-categories.index']);
    $routes->get('expense-categories/create', [ExpenseCategories::class, 'create'], ['as' => 'expense-categories.create']);
    $routes->post('expense-categories', [ExpenseCategories::class, 'store'], ['as' => 'expense-categories.store']);
    $routes->get('expense-categories/(:num)/edit', [ExpenseCategories::class, 'edit'], ['as' => 'expense-categories.edit']);
    $routes->patch('expense-categories/(:num)', [ExpenseCategories::class, 'update'], ['as' => 'expense-categories.update']);
    $routes->delete('expense-categories/(:num)', [ExpenseCategories::class, 'destroy'], ['as' => 'expense-categories.destroy']);

    $routes->get('repeat-expenses', [RepeatExpenses::class, 'index'], ['as' => 'repeat-expenses.index']);
    $routes->get('repeat-expenses/(:num)/edit', [RepeatExpenses::class, 'edit'], ['as' => 'repeat-expenses.edit']);
    $routes->patch('repeat-expenses/(:num)', [RepeatExpenses::class, 'update'], ['as' => 'repeat-expenses.update']);
    $routes->post('repeat-expenses/(:num)/toggle', [RepeatExpenses::class, 'toggle'], ['as' => 'repeat-expenses.toggle']);

    $routes->get('suppliers', [Suppliers::class, 'index'], ['as' => 'suppliers.index']);
    $routes->get('suppliers/create', [Suppliers::class, 'create'], ['as' => 'suppliers.create']);
    $routes->post('suppliers', [Suppliers::class, 'store'], ['as' => 'suppliers.store']);
    $routes->get('suppliers/(:num)', [Suppliers::class, 'show'], ['as' => 'suppliers.show']);
    $routes->get('suppliers/(:num)/edit', [Suppliers::class, 'edit'], ['as' => 'suppliers.edit']);
    $routes->patch('suppliers/(:num)', [Suppliers::class, 'update'], ['as' => 'suppliers.update']);
    $routes->delete('suppliers/(:num)', [Suppliers::class, 'destroy'], ['as' => 'suppliers.destroy']);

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
    // Where the money is
    $routes->get('accounts', [Accounts::class, 'index'], ['as' => 'accounts.index']);
    $routes->get('accounts/start', [Accounts::class, 'start'], ['as' => 'accounts.start']);
    $routes->post('accounts/start', [Accounts::class, 'saveStart'], ['as' => 'accounts.start.save']);
    $routes->get('accounts/create', [Accounts::class, 'create'], ['as' => 'accounts.create']);
    $routes->post('accounts', [Accounts::class, 'store'], ['as' => 'accounts.store']);
    $routes->get('accounts/(:num)', [Accounts::class, 'show'], ['as' => 'accounts.show']);
    $routes->get('accounts/(:num)/edit', [Accounts::class, 'edit'], ['as' => 'accounts.edit']);
    $routes->patch('accounts/(:num)', [Accounts::class, 'update'], ['as' => 'accounts.update']);
    $routes->post('accounts/(:num)/toggle', [Accounts::class, 'toggle'], ['as' => 'accounts.toggle']);
    $routes->get('accounts/(:num)/check', [Accounts::class, 'check'], ['as' => 'accounts.check']);
    $routes->post('accounts/(:num)/check', [Accounts::class, 'saveCheck'], ['as' => 'accounts.check.save']);

    $routes->get('moves/create', [AccountMoves::class, 'create'], ['as' => 'moves.create']);
    $routes->post('moves', [AccountMoves::class, 'store'], ['as' => 'moves.store']);
    $routes->get('moves/(:num)/cancel', [AccountMoves::class, 'cancel'], ['as' => 'moves.cancel']);
    $routes->post('moves/(:num)/cancel', [AccountMoves::class, 'saveCancel'], ['as' => 'moves.cancel.save']);

    $routes->get('reports', [Reports::class, 'index'], ['as' => 'reports.index']);
    $routes->get('reports/export', [Reports::class, 'export'], ['as' => 'reports.export']);
    $routes->get('reports/(:segment)', [Reports::class, 'show'], ['as' => 'reports.show']);
    $routes->get('reports/(:segment)/excel', [Reports::class, 'excel'], ['as' => 'reports.excel']);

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

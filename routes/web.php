<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\BranchContextMiddleware;
use App\Middleware\GuestMiddleware;

return function (Router $r): void {
    $r->get('/', function () {
        header('Location: ' . (Auth::check() ? '/dashboard' : '/login'));
        exit;
    });
    $r->get('/login', 'AuthController@showLogin', [GuestMiddleware::class]);
    $r->post('/login', 'AuthController@login', [GuestMiddleware::class]);
    $r->post('/logout', 'AuthController@logout', [AuthMiddleware::class]);
    $r->get('/logout', function () {
        \App\Core\Auth::logout();
        header('Location: /login');
        exit;
    });
    $r->post('/switch-branch', function () {
        header('Location: /dashboard');
        exit;
    }, [AuthMiddleware::class, BranchContextMiddleware::class]);

    $auth = [AuthMiddleware::class];

    // Dashboard & account
    $r->get('/dashboard', 'DashboardController@index', $auth);
    $r->post('/account/password', 'AuthController@changePassword', $auth);

    // Products
    $r->get('/products', 'ProductsController@index', $auth);
    $r->get('/products/create', 'ProductsController@create', $auth);
    $r->post('/products', 'ProductsController@store', $auth);
    $r->get('/products/{id}/edit', 'ProductsController@edit', $auth);
    $r->post('/products/{id}/update', 'ProductsController@update', $auth);
    $r->post('/products/{id}/images', 'ProductsController@uploadImages', $auth);
    $r->post('/products/{id}/images/{imageId}/primary', 'ProductsController@setPrimaryImage', $auth);
    $r->post('/products/images/{imageId}/delete', 'ProductsController@deleteImage', $auth);
    $r->post('/products/{id}/toggle', 'ProductsController@toggle', $auth);
    $r->get('/products/{id}', 'ProductsController@show', $auth);

    // Master data
    $r->get('/categories', 'CategoriesController@index', $auth);
    $r->post('/categories', 'CategoriesController@store', $auth);
    $r->post('/categories/{id}/update', 'CategoriesController@update', $auth);
    $r->post('/categories/{id}/delete', 'CategoriesController@delete', $auth);

    $r->get('/branches', 'BranchesController@index', $auth);
    $r->post('/branches', 'BranchesController@store', $auth);
    $r->post('/branches/{id}/update', 'BranchesController@update', $auth);

    $r->get('/suppliers', 'PartnersController@suppliers', $auth);
    $r->post('/suppliers', 'PartnersController@supplierStore', $auth);
    $r->post('/suppliers/{id}/update', 'PartnersController@supplierUpdate', $auth);

    $r->get('/customers', 'PartnersController@customers', $auth);
    $r->post('/customers', 'PartnersController@customerStore', $auth);
    $r->post('/customers/{id}/update', 'PartnersController@customerUpdate', $auth);

    // Warehouses & locations
    $r->get('/warehouses', 'WarehousesController@index', $auth);
    $r->post('/warehouses', 'WarehousesController@store', $auth);
    $r->post('/warehouses/{id}/update', 'WarehousesController@update', $auth);
    $r->get('/locations', 'LocationsController@index', $auth);
    $r->post('/locations', 'LocationsController@store', $auth);
    $r->post('/locations/{id}/delete', 'LocationsController@delete', $auth);

    // Inventory
    $r->get('/inventory', 'InventoryController@index', $auth);
    $r->post('/inventory/adjust', 'InventoryController@adjust', $auth);

    // Transactions
    $r->get('/inbound', 'InboundController@index', $auth);
    $r->post('/inbound', 'InboundController@store', $auth);
    $r->get('/inbound/{id}', 'InboundController@show', $auth);
    $r->post('/inbound/{id}/action', 'InboundController@action', $auth);

    $r->get('/outbound', 'OutboundController@index', $auth);
    $r->post('/outbound', 'OutboundController@store', $auth);
    $r->get('/outbound/{id}', 'OutboundController@show', $auth);
    $r->post('/outbound/{id}/action', 'OutboundController@action', $auth);

    $r->get('/transfers', 'TransfersController@index', $auth);
    $r->post('/transfers', 'TransfersController@store', $auth);
    $r->get('/transfers/{id}', 'TransfersController@show', $auth);
    $r->post('/transfers/{id}/action', 'TransfersController@action', $auth);

    $r->get('/stocktakes', 'StocktakesController@index', $auth);
    $r->post('/stocktakes', 'StocktakesController@store', $auth);
    $r->get('/stocktakes/{id}', 'StocktakesController@show', $auth);
    $r->post('/stocktakes/{id}/action', 'StocktakesController@action', $auth);

    $r->get('/returns', 'ReturnsController@index', $auth);
    $r->post('/returns', 'ReturnsController@store', $auth);
    $r->get('/returns/{id}', 'ReturnsController@show', $auth);
    $r->post('/returns/{id}/action', 'ReturnsController@action', $auth);

    // Support chat & tickets
    $r->get('/support', 'SupportController@index', $auth);
    $r->post('/support/ticket/{id}/update', 'SupportController@updateTicket', $auth);
    $r->get('/api/support/tickets', 'SupportController@apiTickets', $auth);
    $r->post('/api/support/tickets', 'SupportController@apiCreateTicket', $auth);
    $r->get('/api/support/tickets/{id}', 'SupportController@apiTicket', $auth);
    $r->post('/api/support/tickets/{id}/messages', 'SupportController@apiReply', $auth);
    $r->post('/api/support/tickets/{id}/close', 'SupportController@apiClose', $auth);

    // Products barcode lookup API
    $r->get('/api/products/lookup', 'ProductsController@apiLookup', $auth);
    $r->get('/api/products/barcode/{code}', 'ProductsController@apiLookupByCode', $auth);

    // Notifications
    $r->get('/notifications', 'NotificationController@index', $auth);
    $r->post('/notifications/read-all', 'NotificationController@markAllRead', $auth);
    $r->post('/notifications/{id}/read', 'NotificationController@markRead', $auth);

    // Audit logs
    $r->get('/audit', 'AuditController@index', $auth);

    // Users & permissions
    $r->get('/users', 'UsersController@index', $auth);
    $r->post('/users', 'UsersController@store', $auth);
    $r->post('/users/{id}/update', 'UsersController@update', $auth);
    $r->post('/users/{id}/toggle', 'UsersController@toggle', $auth);
    $r->post('/users/{id}/reset-password', 'UsersController@resetPassword', $auth);

    // Reports
    $r->get('/reports', 'ReportsController@index', $auth);
};

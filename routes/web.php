<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Pos\PosController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/pos');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/password/change', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [PasswordController::class, 'update']);
});

Route::middleware(['auth', 'ohon.ready'])->prefix('pos')->group(function () {
    Route::get('/', [PosController::class, 'select'])->name('pos.select');
    Route::get('/{campaign}/{center}', [PosController::class, 'screen'])->name('pos.screen');
    Route::post('/{campaign}/{center}/lookup', [PosController::class, 'lookup'])->name('pos.lookup');
    Route::post('/{campaign}/{center}/deliver', [PosController::class, 'deliver'])->name('pos.deliver');
});

use App\Http\Controllers\Admin\BeneficiaryController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\GeoController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\HouseholdController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\ListController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\PortalRequestController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\VerifyController;

Route::middleware(['auth', 'ohon.ready', 'center'])->prefix('center')->name('center.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Center\CenterController::class, 'home'])->name('home');
    Route::get('beneficiaries', [\App\Http\Controllers\Center\CenterController::class, 'beneficiaries'])->name('beneficiaries');
    Route::get('receipts.csv', [\App\Http\Controllers\Center\CenterController::class, 'receiptsCsv'])->name('receipts');
    Route::get('stock', [\App\Http\Controllers\Center\CenterController::class, 'stock'])->name('stock');
    Route::get('staff', [\App\Http\Controllers\Center\CenterController::class, 'staff'])->name('staff');
    Route::post('staff', [\App\Http\Controllers\Center\CenterController::class, 'storeStaff'])->name('staff.store');
    Route::post('staff/{user}/status/{state}', [\App\Http\Controllers\Center\CenterController::class, 'setActive'])->whereNumber('user')->name('staff.active');
    Route::post('staff/{user}/password', [\App\Http\Controllers\Center\CenterController::class, 'resetPassword'])->whereNumber('user')->name('staff.password');
});

Route::middleware(['auth', 'ohon.ready', 'ohon.orgwide'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('dashboard/widgets', [DashboardController::class, 'widgets'])->name('dashboard.widgets');
    Route::get('notifications', [DashboardController::class, 'notifications'])->name('notifications');
    Route::post('notifications/read-all', [DashboardController::class, 'readAll'])->name('notifications.read');
    Route::get('reports', [DashboardController::class, 'reportsIndex'])->name('reports.index');
    Route::get('reports/{key}', [DashboardController::class, 'report'])->name('reports.show');

    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    Route::post('inventory/warehouses', [InventoryController::class, 'storeWarehouse'])->name('inventory.warehouses');
    Route::post('inventory/warehouses/users', [InventoryController::class, 'assignUser'])->name('inventory.warehouse.users');
    Route::post('inventory/items', [InventoryController::class, 'storeItem'])->name('inventory.items');
    Route::post('inventory/receive', [InventoryController::class, 'receive'])->name('inventory.receive');
    Route::post('inventory/issue', [InventoryController::class, 'issue'])->name('inventory.issue');
    Route::post('inventory/transfer', [InventoryController::class, 'transfer'])->name('inventory.transfer');
    Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
    Route::post('inventory/write-off', [InventoryController::class, 'writeOff'])->name('inventory.writeoff');
    Route::post('inventory/reserve', [InventoryController::class, 'reserve'])->name('inventory.reserve');
    Route::post('inventory/reservations/{reservation}/release', [InventoryController::class, 'release'])->name('inventory.release');

    Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::post('approvals/flows', [ApprovalController::class, 'configure'])->name('approvals.flows');
    Route::post('approvals/{approval}/decide', [ApprovalController::class, 'decide'])->name('approvals.decide');

    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('imports/template', [ImportController::class, 'template'])->name('imports.template');
    Route::post('imports', [ImportController::class, 'upload'])->name('imports.upload');
    Route::get('imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('imports/{batch}/confirm', [ImportController::class, 'confirm'])->name('imports.confirm');
    Route::post('imports/{batch}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');
    Route::get('imports/{batch}/errors', [ImportController::class, 'errors'])->name('imports.errors');
    Route::get('export/beneficiaries', [ImportController::class, 'exportBeneficiaries'])->name('export.beneficiaries');
    Route::get('export/campaign/{campaign}', [ImportController::class, 'exportCampaign'])->name('export.campaign');

    Route::get('lists', [ListController::class, 'index'])->name('lists.index');
    Route::post('lists', [ListController::class, 'store'])->name('lists.store');
    Route::get('lists/versions/{version}', [ListController::class, 'show'])->name('lists.show');
    Route::post('lists/versions/{version}/new', [ListController::class, 'newVersion'])->name('lists.new');
    Route::post('lists/versions/{version}/members', [ListController::class, 'addMember'])->name('lists.members.add');
    Route::delete('lists/versions/{version}/members/{beneficiary}', [ListController::class, 'removeMember'])->name('lists.members.remove');
    Route::post('lists/versions/{version}/submit', [ListController::class, 'submit'])->name('lists.submit');

    Route::get('beneficiaries', [BeneficiaryController::class, 'index'])->name('beneficiaries.index');
    Route::get('beneficiaries/create', [BeneficiaryController::class, 'create'])->name('beneficiaries.create');
    Route::post('beneficiaries', [BeneficiaryController::class, 'store'])->name('beneficiaries.store');
    Route::get('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'show'])->name('beneficiaries.show');
    Route::get('beneficiaries/{beneficiary}/edit', [BeneficiaryController::class, 'edit'])->name('beneficiaries.edit');
    Route::put('beneficiaries/{beneficiary}', [BeneficiaryController::class, 'update'])->name('beneficiaries.update');

    Route::get('households', [HouseholdController::class, 'index'])->name('households.index');
    Route::post('households', [HouseholdController::class, 'store'])->name('households.store');
    Route::get('households/{household}', [HouseholdController::class, 'show'])->name('households.show');
    Route::post('households/{household}/members', [HouseholdController::class, 'addMember'])->name('households.members.add');
    Route::delete('households/{household}/members/{beneficiary}', [HouseholdController::class, 'removeMember'])->name('households.members.remove');
    Route::post('households/{household}/head/{beneficiary}', [HouseholdController::class, 'setHead'])->name('households.head');
    Route::post('households/{household}/address', [HouseholdController::class, 'changeAddress'])->name('households.address');

    Route::get('geo', [GeoController::class, 'index'])->name('geo.index');
    Route::post('geo/centers', [GeoController::class, 'storeCenter'])->name('geo.centers.store');
    Route::post('geo/centers/{center}/toggle', [GeoController::class, 'toggleCenter'])->name('geo.centers.toggle');
    Route::post('geo/areas', [GeoController::class, 'storeArea'])->name('geo.areas.store');
    Route::post('geo/areas/{area}/centers', [GeoController::class, 'mapCenter'])->name('geo.areas.centers');

    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::post('aid-types', [CampaignController::class, 'storeAidType'])->name('aidtypes.store');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::post('campaigns/{campaign}/items', [CampaignController::class, 'setItem'])->name('campaigns.items');
    Route::post('campaigns/{campaign}/status', [CampaignController::class, 'transition'])->name('campaigns.status');
    Route::post('campaigns/{campaign}/entitlements', [CampaignController::class, 'generateEntitlements'])->name('campaigns.entitlements');
    Route::post('campaigns/{campaign}/assignments/generate', [CampaignController::class, 'generateAssignments'])->name('campaigns.assignments.generate');
    Route::get('campaigns/{campaign}/assignments', [CampaignController::class, 'assignments'])->name('campaigns.assignments');
    Route::post('campaigns/{campaign}/assignments/{assignment}/reassign', [CampaignController::class, 'reassign'])->name('campaigns.reassign');
    Route::post('campaigns/{campaign}/entitlements/{entitlement}/close', [CampaignController::class, 'closeEntitlement'])->name('campaigns.close');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
    Route::post('users/{user}/sessions/terminate', [UserController::class, 'terminateSessions'])->name('users.sessions.terminate');
    Route::delete('users/{user}/sessions/{session}', [UserController::class, 'terminateSession'])->name('users.session.terminate');
    Route::post('users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('documents/report', [DocumentController::class, 'issueReport'])->name('documents.report');
    Route::post('documents/event', [DocumentController::class, 'issueEvent'])->name('documents.event');
    Route::post('documents/list/{version}', [DocumentController::class, 'issueList'])->name('documents.list');
    Route::post('documents/delivery/{receipt}', [DocumentController::class, 'issueDelivery'])->name('documents.delivery');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::post('documents/{document}/cancel', [DocumentController::class, 'cancel'])->name('documents.cancel');
    Route::post('documents/{document}/replace', [DocumentController::class, 'replace'])->name('documents.replace');

    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('backups', [BackupController::class, 'run'])->name('backups.run');
    Route::post('backups/upload', [BackupController::class, 'upload'])->name('backups.upload');
    Route::post('backups/{backup}/verify', [BackupController::class, 'verify'])->name('backups.verify');
    Route::get('backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
    Route::get('backups/{backup}/restore', [BackupController::class, 'restoreForm'])->name('backups.restore');
    Route::post('backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore.do');

    Route::get('portal-requests', [PortalRequestController::class, 'index'])->name('portal.index');
    Route::get('portal-requests/{request}', [PortalRequestController::class, 'show'])->name('portal.show');
    Route::post('portal-requests/{request}/approve', [PortalRequestController::class, 'approve'])->name('portal.approve');
    Route::post('portal-requests/{request}/reject', [PortalRequestController::class, 'reject'])->name('portal.reject');
});

// Public: document verification (no personal data) and the beneficiary portal (off unless OHON_PORTAL_MODE is set).
Route::match(['get', 'post'], '/verify/{number}', [VerifyController::class, 'show'])->middleware('throttle:60,1')->name('documents.verify');

Route::middleware('portal')->prefix('portal')->name('portal.')->group(function () {
    Route::get('/', [PortalController::class, 'home'])->name('home');
    Route::get('/request', [PortalController::class, 'form'])->name('form');
    Route::post('/request', [PortalController::class, 'submit'])->middleware('throttle:6,1')->name('submit');
    Route::get('/track', [PortalController::class, 'track'])->name('track');
    Route::post('/track', [PortalController::class, 'track'])->middleware('throttle:10,1')->name('track.check');
    Route::get('/me', [PortalController::class, 'me'])->name('me');
    Route::post('/me', [PortalController::class, 'me'])->middleware('throttle:10,1')->name('me.check');
});

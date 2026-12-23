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
    Route::get('exports', [\App\Http\Controllers\Admin\ExportController::class, 'index'])->name('exports.index');
    Route::post('exports/{kind}', [\App\Http\Controllers\Admin\ExportController::class, 'center'])->name('exports.create');
    Route::get('exports/{id}/download', [\App\Http\Controllers\Admin\ExportController::class, 'download'])->whereUuid('id')->name('exports.download');
    Route::get('receipts.csv', [\App\Http\Controllers\Center\CenterController::class, 'receiptsCsv'])->name('receipts');
    Route::get('stock', [\App\Http\Controllers\Center\CenterController::class, 'stock'])->name('stock');
    Route::get('staff', [\App\Http\Controllers\Center\CenterController::class, 'staff'])->name('staff');
    Route::post('staff', [\App\Http\Controllers\Center\CenterController::class, 'storeStaff'])->name('staff.store');
    Route::post('staff/{user}/status/{state}', [\App\Http\Controllers\Center\CenterController::class, 'setActive'])->whereNumber('user')->name('staff.active');
    Route::post('switch', [\App\Http\Controllers\Center\CenterController::class, 'switch'])->name('switch');
    Route::get('settings', [\App\Http\Controllers\Center\CenterController::class, 'settings'])->name('settings');
    Route::put('settings', [\App\Http\Controllers\Center\CenterController::class, 'saveSettings'])->name('settings.save');
    Route::get('activity', [\App\Http\Controllers\Center\CenterController::class, 'activity'])->name('activity');
    Route::get('campaigns',[\App\Http\Controllers\Center\CenterCampaignController::class,'index'])->name('campaigns.index');
    Route::post('campaigns',[\App\Http\Controllers\Center\CenterCampaignController::class,'store'])->name('campaigns.store');
    Route::patch('campaigns/{campaign}',[\App\Http\Controllers\Center\CenterCampaignController::class,'update'])->name('campaigns.update');
    Route::post('staff/existing', [\App\Http\Controllers\Center\CenterController::class, 'addExisting'])->name('staff.existing');
    Route::get('staff/{user}/photo', [\App\Http\Controllers\Center\CenterController::class, 'staffPhoto'])->whereNumber('user')->name('staff.photo');
    Route::patch('staff/{user}/profile', [\App\Http\Controllers\Center\CenterController::class, 'editStaff'])->whereNumber('user')->name('staff.profile');
    Route::post('staff/{user}/role', [\App\Http\Controllers\Center\CenterController::class, 'changeRole'])->whereNumber('user')->name('staff.role');
    Route::post('staff/{user}/password', [\App\Http\Controllers\Center\CenterController::class, 'resetPassword'])->whereNumber('user')->name('staff.password');
});

Route::get('/org', fn () => redirect()->route('admin.dashboard'))->middleware(['auth', 'ohon.ready', 'ohon.orgwide']);
Route::middleware(['auth','ohon.ready'])->prefix('incidents')->name('incidents.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Incidents\IncidentController::class,'index'])->name('index');
    Route::get('create', [\App\Http\Controllers\Incidents\IncidentController::class,'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\Incidents\IncidentController::class,'store'])->name('store');
    Route::get('{id}', [\App\Http\Controllers\Incidents\IncidentController::class,'show'])->whereUuid('id')->name('show');
    Route::patch('{id}', [\App\Http\Controllers\Incidents\IncidentController::class,'update'])->whereUuid('id')->name('update');
    Route::get('{id}/attachment', [\App\Http\Controllers\Incidents\IncidentController::class,'attachment'])->whereUuid('id')->name('attachment');
});
Route::get('forms', [\App\Http\Controllers\Forms\PublicFormController::class,'index'])->middleware(['auth','ohon.ready'])->name('forms.index');
Route::get('forms/{id}', [\App\Http\Controllers\Forms\PublicFormController::class,'show'])->whereUuid('id')->name('forms.fill');
Route::post('forms/{id}', [\App\Http\Controllers\Forms\PublicFormController::class,'store'])->whereUuid('id')->middleware('throttle:20,1')->name('forms.submit');

Route::prefix('forms/{id}/registration')->group(function () {
    Route::get('{step}', [\App\Http\Controllers\Forms\BeneficiaryRegistrationController::class,'show'])
        ->whereUuid('id')->whereIn('step',['challenge','application','update'])->name('forms.registration.show');
    Route::post('{step}', [\App\Http\Controllers\Forms\BeneficiaryRegistrationController::class,'store'])
        ->whereUuid('id')->whereIn('step',['start','challenge','application','update'])->middleware('throttle:30,1')->name('forms.registration.store');
});

Route::middleware(['auth','ohon.ready'])->prefix('admin/approvals')->name('admin.approvals.')->group(function () {
    Route::get('/',[ApprovalController::class,'index'])->name('index');
    Route::post('flows',[ApprovalController::class,'configure'])->name('flows');
    Route::post('policies',[ApprovalController::class,'policy'])->name('policy');
    Route::post('{approval}/decide',[ApprovalController::class,'decide'])->whereUuid('approval')->name('decide');
});

Route::middleware(['auth', 'ohon.ready', 'ohon.orgwide'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::prefix('forms')->name('forms.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\FormsController::class,'index'])->name('index');
        Route::post('registration', [\App\Http\Controllers\Admin\FormsController::class,'createRegistration'])->name('registration.create');
        Route::get('edit/{id?}', [\App\Http\Controllers\Admin\FormsController::class,'editor'])->whereUuid('id')->name('editor');
        Route::post('edit/{id?}', [\App\Http\Controllers\Admin\FormsController::class,'save'])->whereUuid('id')->name('save');
        Route::post('{id}/transition', [\App\Http\Controllers\Admin\FormsController::class,'transition'])->whereUuid('id')->name('transition');
        Route::post('{id}/duplicate', [\App\Http\Controllers\Admin\FormsController::class,'duplicate'])->whereUuid('id')->name('duplicate');
        Route::get('{id}/print', [\App\Http\Controllers\Admin\FormsController::class,'print'])->whereUuid('id')->name('print');
        Route::get('{id}/preview', [\App\Http\Controllers\Admin\FormsController::class,'preview'])->whereUuid('id')->name('preview');
        Route::get('{id}/submissions', [\App\Http\Controllers\Admin\FormsController::class,'submissions'])->whereUuid('id')->name('submissions');
        Route::get('{id}/export', [\App\Http\Controllers\Admin\FormsController::class,'export'])->whereUuid('id')->name('export');
        Route::post('{id}/submissions/{submission}', [\App\Http\Controllers\Admin\FormsController::class,'review'])->whereUuid(['id','submission'])->name('review');
    });
    Route::get('organization', [\App\Http\Controllers\Admin\OrgController::class, 'show'])->name('organization.show');
    Route::put('organization', [\App\Http\Controllers\Admin\OrgController::class, 'update'])->name('organization.update');
    Route::get('organization/logo', [\App\Http\Controllers\Admin\OrgController::class, 'logo'])->name('organization.logo');
    Route::post('beneficiaries/{beneficiary}/family', [\App\Http\Controllers\Admin\FamilyController::class, 'create'])->name('family.create');
    Route::post('beneficiaries/{beneficiary}/family/member', [\App\Http\Controllers\Admin\FamilyController::class, 'member'])->name('family.member');
    Route::post('beneficiaries/{beneficiary}/family/kinship', [\App\Http\Controllers\Admin\FamilyController::class, 'kinship'])->name('family.kinship');
    Route::post('dashboard/widgets', [DashboardController::class, 'widgets'])->name('dashboard.widgets');
    Route::get('notifications', [DashboardController::class, 'notifications'])->name('notifications');
    Route::post('notifications/read-all', [DashboardController::class, 'readAll'])->name('notifications.read');
    Route::get('reports', [DashboardController::class, 'reportsIndex'])->name('reports.index');
    Route::get('reports/{key}', [DashboardController::class, 'report'])->name('reports.show');

    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    Route::post('inventory/warehouses', [InventoryController::class, 'storeWarehouse'])->name('inventory.warehouses');
    Route::post('inventory/warehouses/users', [InventoryController::class, 'assignUser'])->name('inventory.warehouse.users');
    Route::patch('inventory/items/{item}',[InventoryController::class,'updateItem'])->whereUuid('item')->name('inventory.items.update');
    Route::post('inventory/items', [InventoryController::class, 'storeItem'])->name('inventory.items');
    Route::get('inventory/receipt-batches', [InventoryController::class, 'receiptBatches'])->name('inventory.receipt-batches');
    Route::post('inventory/receive', [InventoryController::class, 'receive'])->name('inventory.receive');
    Route::post('inventory/issue', [InventoryController::class, 'issue'])->name('inventory.issue');
    Route::post('inventory/transfer', [InventoryController::class, 'transfer'])->name('inventory.transfer');
    Route::post('inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
    Route::post('inventory/write-off', [InventoryController::class, 'writeOff'])->name('inventory.writeoff');
    Route::post('inventory/reserve', [InventoryController::class, 'reserve'])->name('inventory.reserve');
    Route::post('inventory/reservations/{reservation}/release', [InventoryController::class, 'release'])->name('inventory.release');

    Route::get('data-requirements', [\App\Http\Controllers\Admin\IntakePolicyController::class, 'edit'])->name('intake.edit');
    Route::put('data-requirements', [\App\Http\Controllers\Admin\IntakePolicyController::class, 'save'])->name('intake.save');
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('imports/template', [ImportController::class, 'template'])->name('imports.template');
    Route::get('imports/workbook', [ImportController::class, 'workbook'])->name('imports.workbook');
    Route::post('imports', [ImportController::class, 'upload'])->name('imports.upload');
    Route::get('imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('imports/{batch}/review', [ImportController::class, 'review'])->name('imports.review');
    Route::get('imports/{batch}/repaired', [ImportController::class, 'repaired'])->name('imports.repaired');
    Route::post('imports/{batch}/confirm', [ImportController::class, 'confirm'])->name('imports.confirm');
    Route::post('imports/{batch}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');
    Route::get('imports/{batch}/errors', [ImportController::class, 'errors'])->name('imports.errors');
    Route::get('exports', [\App\Http\Controllers\Admin\ExportController::class, 'index'])->name('exports.index');
    Route::post('exports/beneficiaries', [\App\Http\Controllers\Admin\ExportController::class, 'beneficiaries'])->name('exports.beneficiaries');
    Route::post('exports/campaign/{campaign}', [\App\Http\Controllers\Admin\ExportController::class, 'campaign'])->name('exports.campaign');
    Route::post('exports/reports/{report}', [\App\Http\Controllers\Admin\ExportController::class, 'report'])->name('exports.report');
    Route::post('exports/import-repaired/{batch}', [\App\Http\Controllers\Admin\ExportController::class, 'importRepaired'])->whereUuid('batch')->name('exports.import-repaired');
    Route::post('exports/import-errors/{batch}', [\App\Http\Controllers\Admin\ExportController::class, 'importErrors'])->whereUuid('batch')->name('exports.import-errors');
    Route::get('exports/{id}/download', [\App\Http\Controllers\Admin\ExportController::class, 'download'])->whereUuid('id')->name('exports.download');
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
    Route::get('households/register', [HouseholdController::class, 'registration'])->name('households.registration');
    Route::post('households/register', [HouseholdController::class, 'register'])->name('households.register');
    Route::get('households/people', [HouseholdController::class, 'people'])->name('households.people');

    Route::get('households/{household}', [HouseholdController::class, 'show'])->name('households.show');
    Route::put('households/{household}', [HouseholdController::class, 'update'])->name('households.update');
    Route::post('households/{household}/members', [HouseholdController::class, 'addMember'])->name('households.members.add');
    Route::delete('households/{household}/residents/{resident}', [HouseholdController::class, 'removeResident'])->name('households.residents.remove');
    Route::delete('households/{household}/members/{beneficiary}', [HouseholdController::class, 'removeMember'])->name('households.members.remove');
    Route::post('households/{household}/head/{beneficiary}', [HouseholdController::class, 'setHead'])->name('households.head');
    Route::post('households/{household}/address', [HouseholdController::class, 'changeAddress'])->name('households.address');

    Route::post('geo/levels', [GeoController::class, 'saveLevel'])->name('geo.levels.save');
    Route::get('geo', [GeoController::class, 'index'])->name('geo.index');
    Route::get('centers/{center}', [\App\Http\Controllers\Admin\CenterViewController::class, 'show'])->name('centers.show');
    Route::post('geo/centers', [GeoController::class, 'storeCenter'])->name('geo.centers.store');
    Route::put('geo/centers/{center}', [GeoController::class, 'updateCenter'])->name('geo.centers.update');
    Route::post('geo/areas/{area}/reorder', [GeoController::class, 'reorder'])->name('geo.areas.reorder');
    Route::post('geo/centers/{center}/toggle', [GeoController::class, 'toggleCenter'])->name('geo.centers.toggle');
    Route::post('geo/areas', [GeoController::class, 'storeArea'])->name('geo.areas.store');
    Route::put('geo/areas/{area}', [GeoController::class, 'updateArea'])->name('geo.areas.update');
    Route::post('geo/areas/{area}/merge', [GeoController::class, 'mergeArea'])->name('geo.areas.merge');
    Route::post('geo/areas/{area}/centers', [GeoController::class, 'mapCenter'])->name('geo.areas.centers');

    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::get('aid-types', [\App\Http\Controllers\Admin\AidTypeController::class, 'index'])->name('aid-types.index');
    Route::get('aid-types/{aidType}', [\App\Http\Controllers\Admin\AidTypeController::class, 'index'])->name('aid-types.edit');
    Route::post('aid-types/new', [\App\Http\Controllers\Admin\AidTypeController::class, 'save'])->name('aid-types.create');
    Route::put('aid-types/{aidType}', [\App\Http\Controllers\Admin\AidTypeController::class, 'save'])->name('aid-types.update');
    Route::post('aid-types', [CampaignController::class, 'storeAidType'])->name('aidtypes.store');
    Route::patch('campaigns/{campaign}/dates', [CampaignController::class, 'dates'])->name('campaigns.dates');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::post('campaigns/{campaign}/eligibility', [CampaignController::class,'eligibility'])->name('campaigns.eligibility');
    Route::post('campaigns/{campaign}/items', [CampaignController::class, 'setItem'])->name('campaigns.items');
    Route::post('campaigns/{campaign}/status', [CampaignController::class, 'transition'])->name('campaigns.status');
    Route::post('campaigns/{campaign}/entitlements', [CampaignController::class, 'generateEntitlements'])->name('campaigns.entitlements');
    Route::get('campaigns/{campaign}/receipts', [CampaignController::class, 'receipts'])->name('campaigns.receipts');
    Route::post('campaigns/{campaign}/receipts/{receipt}/cancel', [CampaignController::class, 'cancelReceipt'])->name('campaigns.receipts.cancel');
    Route::post('campaigns/{campaign}/assignments/generate', [CampaignController::class, 'generateAssignments'])->name('campaigns.assignments.generate');
    Route::get('campaigns/{campaign}/assignments', [CampaignController::class, 'assignments'])->name('campaigns.assignments');
    Route::post('campaigns/{campaign}/assignments/{assignment}/reassign', [CampaignController::class, 'reassign'])->name('campaigns.reassign');
    Route::post('campaigns/{campaign}/entitlements/{entitlement}/close', [CampaignController::class, 'closeEntitlement'])->name('campaigns.close');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}/photo', [UserController::class, 'photo'])->whereNumber('user')->name('users.photo');
    Route::patch('users/{user}/profile', [UserController::class, 'updateProfile'])->name('users.profile');
    Route::post('users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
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

Route::fallback(fn () => abort(404));

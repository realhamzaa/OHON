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

Route::middleware(['auth', 'ohon.ready'])->prefix('admin')->name('admin.')->group(function () {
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
});

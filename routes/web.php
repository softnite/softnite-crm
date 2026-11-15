<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Agent;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Master;
use Illuminate\Support\Facades\Route;

/*
 * Softnite CRM — screens.
 * Operator and Facebook webhooks are in routes/hooks.php (no login, no session).
 */

Route::get('/', HomeController::class)->name('home');
Route::post('/language', [HomeController::class, 'language'])->name('language');

/* Master Admin (Softnite): Admins, packages, usage. */
Route::middleware(['auth', 'role:master'])->prefix('master')->name('master.')->group(function () {
    Route::get('/', [Master\DashboardController::class, 'index'])->name('dashboard');
    Route::get('admins', [Master\AdminController::class, 'index'])->name('admins');
    Route::post('admins', [Master\AdminController::class, 'store']);
    Route::put('admins/{tenant}', [Master\AdminController::class, 'update']);
    Route::post('admins/{tenant}/login-as', [Master\AdminController::class, 'loginAs']);
    Route::get('packages', [Master\PackageController::class, 'index'])->name('packages');
    Route::post('packages', [Master\PackageController::class, 'store']);
    Route::put('packages/{package}', [Master\PackageController::class, 'update']);
});

/* Back to Master Admin after "Login as Admin". */
Route::post('/stop-login-as', [Master\AdminController::class, 'stopLoginAs'])->middleware('auth');

/* Admin and sub-admins: run the call center. */
Route::middleware(['auth', 'role:manager'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    Route::get('agents', [Admin\AgentController::class, 'index'])->name('agents');
    Route::post('agents', [Admin\AgentController::class, 'store']);
    Route::put('agents/{user}', [Admin\AgentController::class, 'update']);

    Route::get('groups', [Admin\GroupController::class, 'index'])->name('groups');
    Route::post('groups', [Admin\GroupController::class, 'store']);
    Route::put('groups/{group}', [Admin\GroupController::class, 'update']);
    Route::delete('groups/{group}', [Admin\GroupController::class, 'destroy']);

    Route::get('numbers', [Admin\NumberController::class, 'index'])->name('numbers');
    Route::post('numbers', [Admin\NumberController::class, 'store']);
    Route::post('numbers/import', [Admin\NumberController::class, 'import']);
    Route::put('numbers/{number}', [Admin\NumberController::class, 'update']);

    Route::get('campaigns', [Admin\CampaignController::class, 'index'])->name('campaigns');
    Route::post('campaigns', [Admin\CampaignController::class, 'store']);
    Route::get('campaigns/{campaign}', [Admin\CampaignController::class, 'show'])->name('campaigns.show');
    Route::put('campaigns/{campaign}', [Admin\CampaignController::class, 'update']);
    Route::put('campaigns/{campaign}/scripts/{language}', [Admin\CampaignController::class, 'saveScript']);

    Route::get('leads', [Admin\LeadController::class, 'index'])->name('leads');
    Route::post('leads', [Admin\LeadController::class, 'store']);
    Route::post('leads/upload', [Admin\LeadController::class, 'upload']);
    Route::get('leads/template', [Admin\LeadController::class, 'template']);
    Route::post('leads/assign', [Admin\LeadController::class, 'assign']);
    Route::post('leads/transfer', [Admin\LeadController::class, 'transfer']);
    Route::get('leads/{lead}', [Admin\LeadController::class, 'show'])->name('leads.show');
    Route::post('leads/{lead}/reveal', [Admin\LeadController::class, 'reveal']);

    Route::get('calls', [Admin\CallController::class, 'index'])->name('calls');
    Route::get('calls/{call}/recording', [Admin\CallController::class, 'recording']);
    Route::post('calls/{call}/score', [Admin\CallController::class, 'score']);

    Route::get('reports/calls', [Admin\ReportController::class, 'calls'])->name('reports.calls');
    Route::get('reports/quality', [Admin\ReportController::class, 'quality'])->name('reports.quality');
    Route::get('reports/productivity', [Admin\ReportController::class, 'productivity'])->name('reports.productivity');
    Route::get('reports/attendance', [Admin\ReportController::class, 'attendance'])->name('reports.attendance');

    Route::middleware('role:admin')->group(function () {
        Route::get('settings', [Admin\SettingsController::class, 'index'])->name('settings');
        Route::put('settings', [Admin\SettingsController::class, 'update']);
        Route::post('settings/dnd', [Admin\SettingsController::class, 'addDnd']);
        Route::post('settings/holidays', [Admin\SettingsController::class, 'addHoliday']);
        Route::delete('settings/holidays/{holiday}', [Admin\SettingsController::class, 'removeHoliday']);
    });
});

/* Agents: the mobile app (PWA). */
Route::middleware(['auth', 'role:agent', 'agent.presence'])->prefix('agent')->name('agent.')->group(function () {
    Route::get('/', [Agent\HomeController::class, 'index'])->name('home');
    Route::get('live', [Agent\HomeController::class, 'live'])->name('live');
    Route::post('status', [Agent\HomeController::class, 'status']);
    Route::post('language', [Agent\HomeController::class, 'language']);
    Route::get('calls', [Agent\HomeController::class, 'calls'])->name('calls');
    Route::get('leads/{lead}', [Agent\LeadController::class, 'show'])->name('leads.show');
    Route::post('leads/{lead}/outcome', [Agent\LeadController::class, 'outcome']);
    Route::post('leads/{lead}/call', [Agent\LeadController::class, 'call']);
});

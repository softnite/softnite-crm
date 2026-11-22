<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Agent;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\CallVoiceController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatGroupController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\GroupCallController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\Master;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\Partner;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\SalaryStatementController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingVideoController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\VideoCallController;
use Illuminate\Support\Facades\Route;

/*
 * Softnite CRM — screens.
 * Operator and Facebook webhooks are in routes/hooks.php (no login, no session).
 */

Route::get('/', HomeController::class)->name('home');
Route::post('/language', [HomeController::class, 'language'])->name('language');

/* Master Admin (Softnite): Admins, packages, usage. */
Route::middleware(['auth', 'role:master'])
    ->prefix('master')
    ->name('master.')
    ->group(function () {
        Route::get('/', [Master\DashboardController::class, 'index'])->name('dashboard');
        Route::get('admins', [Master\AdminController::class, 'index'])->name('admins');
        Route::get('pincode/{pincode}', [Master\AdminController::class, 'pincode'])
            ->where('pincode', '[0-9]{6}')
            ->middleware('throttle:60,1');
        Route::get('admins/export', [Master\AdminController::class, 'export'])->middleware('throttle:10,1');
        Route::get('numbers', [Master\NumberController::class, 'index'])->name('numbers');
        Route::post('numbers', [Master\NumberController::class, 'store']);
        Route::post('numbers/import', [Master\NumberController::class, 'import'])->middleware('throttle:20,1');
        Route::get('numbers/template', [Master\NumberController::class, 'template']);
        Route::get('numbers/export', [Master\NumberController::class, 'export'])->middleware('throttle:10,1');
        Route::put('numbers/{number}', [Master\NumberController::class, 'update']);
        Route::post('numbers/{number}/toggle', [Master\NumberController::class, 'toggle']);
        Route::post('numbers/{number}/release', [Master\NumberController::class, 'release']);
        Route::delete('numbers/{number}', [Master\NumberController::class, 'destroy']);
        Route::get('partners', [Master\PartnerController::class, 'index'])->name('partners');
        Route::post('partners', [Master\PartnerController::class, 'store']);
        Route::put('partners/{partner}', [Master\PartnerController::class, 'update']);
        Route::post('admins', [Master\AdminController::class, 'store']);
        Route::put('admins/{tenant}', [Master\AdminController::class, 'update']);
        Route::post('admins/{tenant}/login-as', [Master\AdminController::class, 'loginAs']);
        Route::post('admins/{tenant}/logo', [Master\AdminController::class, 'logo']);
        Route::put('admins/{tenant}/password', [Master\AdminController::class, 'resetPassword'])->middleware('throttle:10,1');
        Route::get('admins/{tenant}/wallet', [Master\WalletController::class, 'show'])->name('wallet');
        Route::post('admins/{tenant}/wallet', [Master\WalletController::class, 'addMoney']);
        Route::put('admins/{tenant}/video', [Master\WalletController::class, 'videoSettings']);
        Route::put('admins/{tenant}/minute-rates', [Master\WalletController::class, 'minuteRates']);
        Route::put('admins/{tenant}/maintenance', [Master\WalletController::class, 'maintenance']);
        Route::put('admins/{tenant}/billing-mode', [Master\WalletController::class, 'billingMode']);
        // Softnite staff: agents on Softnite's own payroll (inside an Admin's account)
        Route::get('staff', [Master\StaffController::class, 'agents'])->name('staff');
        Route::put('staff/{tenant}/agents/{user}', [Master\StaffController::class, 'setPayroll'])->whereNumber('user');
        Route::get('staff/leaves', [Master\StaffController::class, 'leaves'])->name('staff.leaves');
        Route::put('staff/{tenant}/leaves/{leave}', [Master\StaffController::class, 'decideLeave'])->whereNumber('leave');
        Route::get('staff/{tenant}/payroll', [Master\StaffController::class, 'payroll'])->name('staff.payroll');
        Route::put('staff/{tenant}/payroll/profiles/{user}', [Master\StaffController::class, 'saveProfile'])->whereNumber('user');
        Route::post('staff/{tenant}/payroll/advances/{user}', [Master\StaffController::class, 'addAdvance'])->whereNumber('user');
        Route::post('staff/{tenant}/payroll/generate', [Master\StaffController::class, 'generate']);
        Route::post('staff/{tenant}/payroll/payslips/{payslip}/paid', [Master\StaffController::class, 'markPaid'])->whereNumber(
            'payslip',
        );
        Route::get('staff/{tenant}/payroll/slips/{payslip}', [Master\StaffController::class, 'slip'])->whereNumber('payslip');
        Route::get('staff/{tenant}/payroll/remittance', [Master\StaffController::class, 'remittance']);
        Route::get('billing', [Master\BillingController::class, 'index'])->name('billing');
        Route::get('billing/export', [Master\BillingController::class, 'export'])->middleware('throttle:10,1');
        Route::get('billing/create', [Master\BillingController::class, 'create']);
        Route::get('billing/admin/{tenant}', [Master\BillingController::class, 'admin']);
        Route::get('billing/quote/{tenant}', [Master\BillingController::class, 'quote']);
        Route::get('billing/settings', [Master\BillingSettingsController::class, 'show']);
        Route::put('billing/settings', [Master\BillingSettingsController::class, 'save']);
        Route::post('billing/test-razorpay', [Master\BillingSettingsController::class, 'testRazorpay'])->middleware(
            'throttle:10,1',
        );
        Route::post('billing/test-zoho', [Master\BillingSettingsController::class, 'testZoho'])->middleware('throttle:10,1');
        Route::post('billing/sync-zoho', [Master\BillingSettingsController::class, 'syncZoho'])->middleware('throttle:10,1');
        Route::post('billing', [Master\BillingController::class, 'store'])->middleware('throttle:30,1');
        Route::get('billing/bills/{invoice}/pdf', [Master\BillingController::class, 'pdf']);
        Route::get('billing/{invoice}', [Master\BillingController::class, 'show'])->whereNumber('invoice');
        Route::post('billing/{invoice}/link', [Master\BillingController::class, 'link'])->middleware('throttle:20,1');
        Route::post('billing/{invoice}/check', [Master\BillingController::class, 'check'])->middleware('throttle:20,1');
        Route::post('billing/{invoice}/paid', [Master\BillingController::class, 'markPaid']);
        Route::post('billing/{invoice}/email', [Master\BillingController::class, 'email'])->middleware('throttle:20,1');
        Route::post('billing/{invoice}/zoho', [Master\BillingController::class, 'zoho'])->middleware('throttle:20,1');
        Route::post('billing/{invoice}/cancel', [Master\BillingController::class, 'cancel']);
        Route::get('paid-services', [Master\PaidServiceController::class, 'index'])->name('paid-services');
        Route::put('paid-services/group-video', [Master\PaidServiceController::class, 'saveGroupVideo']);
        Route::put('paid-services/recording', [Master\PaidServiceController::class, 'saveRecording']);
        Route::post('paid-services/test-livekit', [Master\PaidServiceController::class, 'testLiveKit'])->middleware('throttle:10,1');
        Route::put('admins/{tenant}/service-prices', [Master\PaidServiceController::class, 'ownPrices']);
        Route::get('packages', [Master\PackageController::class, 'index'])->name('packages');
        Route::post('packages', [Master\PackageController::class, 'store']);
        Route::put('packages/{package}', [Master\PackageController::class, 'update']);
    });

/* Back to Master Admin after "Login as Admin". */
Route::post('/stop-login-as', [Master\AdminController::class, 'stopLoginAs'])->middleware('auth');

/* My account (every role): change my own password. */
Route::middleware('auth')->group(function () {
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::put('/account', [AccountController::class, 'update'])->middleware('throttle:6,1');
    // 2-step verification and trusted computers
    Route::get('/two-factor', [TwoFactorController::class, 'challenge']);
    Route::post('/two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:6,1');
    Route::post('/trusted-computer', [TwoFactorController::class, 'answerTrust'])->middleware('throttle:10,1');
    Route::post('/account/two-factor', [TwoFactorController::class, 'start']);
    Route::post('/account/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:6,1');
    Route::delete('/account/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:6,1');
    Route::post('/account/trusted-computers/forget', [TwoFactorController::class, 'forgetDevices']);
});

/* Admin and sub-admins: run the call center. A sub-admin opens only the menus given (App\Support\Menus). */
Route::middleware(['auth', 'role:manager', 'menu'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

        Route::get('services', [Admin\ServiceController::class, 'index'])->name('services');
        Route::get('services/export/{kind}', [Admin\ServiceController::class, 'export'])->whereIn('kind', ['agent', 'partner']);
        Route::post('services/agent', [Admin\ServiceController::class, 'storeAgentService']);
        Route::put('services/agent/{service}', [Admin\ServiceController::class, 'updateAgentService']);
        Route::delete('services/agent/{service}', [Admin\ServiceController::class, 'destroyAgentService']);
        Route::post('services/partner', [Admin\ServiceController::class, 'storePartnerService']);
        Route::put('services/partner/{service}', [Admin\ServiceController::class, 'updatePartnerService']);
        Route::delete('services/partner/{service}', [Admin\ServiceController::class, 'destroyPartnerService']);
        Route::get('requests', [Admin\RequestController::class, 'index'])->name('requests');
        Route::get('requests/export', [Admin\RequestController::class, 'export'])->middleware('throttle:10,1');
        Route::put('requests/{signup}', [Admin\RequestController::class, 'update']);

        Route::get('agents/export', [Admin\AgentController::class, 'export'])->middleware('throttle:10,1');
        Route::get('agents', [Admin\AgentController::class, 'index'])->name('agents');
        Route::post('agents', [Admin\AgentController::class, 'store']);
        Route::put('agents/{user}', [Admin\AgentController::class, 'update']);

        Route::get('groups', [Admin\GroupController::class, 'index'])->name('groups');
        Route::post('groups', [Admin\GroupController::class, 'store']);
        Route::put('groups/{group}', [Admin\GroupController::class, 'update']);
        Route::delete('groups/{group}', [Admin\GroupController::class, 'destroy']);

        Route::get('numbers', [Admin\NumberController::class, 'index'])->name('numbers');
        Route::put('numbers/{number}', [Admin\NumberController::class, 'update']);

        Route::get('call-flows', [Admin\CallFlowController::class, 'index'])->name('call-flows');
        Route::post('call-flows', [Admin\CallFlowController::class, 'store']);
        Route::put('call-flows/hold-music', [Admin\CallFlowController::class, 'holdMusic']);
        Route::post('call-flows/audio', [Admin\CallFlowController::class, 'audio'])->middleware('throttle:60,1');
        Route::get('call-flows/{flow}', [Admin\CallFlowController::class, 'show']);
        Route::put('call-flows/{flow}', [Admin\CallFlowController::class, 'update']);
        Route::delete('call-flows/{flow}', [Admin\CallFlowController::class, 'destroy']);
        Route::get('call-flows/{flow}/try', [Admin\CallFlowController::class, 'tryIt']);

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
        Route::get('calls/{call}/steps', [Admin\CallController::class, 'steps']);
        Route::post('calls/{call}/score', [Admin\CallController::class, 'score']);

        Route::get('reports/calls', [Admin\ReportController::class, 'calls'])->name('reports.calls');
        Route::get('reports/quality/export', [Admin\ReportController::class, 'exportQuality']);
        Route::get('reports/productivity/export', [Admin\ReportController::class, 'exportProductivity']);
        Route::get('reports/attendance/export', [Admin\ReportController::class, 'exportAttendance']);
        Route::get('reports/quality', [Admin\ReportController::class, 'quality'])->name('reports.quality');
        Route::get('reports/productivity', [Admin\ReportController::class, 'productivity'])->name('reports.productivity');
        Route::get('reports/attendance', [Admin\ReportController::class, 'attendance'])->name('reports.attendance');

        Route::middleware('role:admin')->group(function () {
            Route::get('plan', [Admin\PlanController::class, 'index'])->name('plan');
            Route::post('plan/renew', [Admin\PlanController::class, 'renew'])->middleware('throttle:10,1');
            Route::post('plan/maintenance', [Admin\PlanController::class, 'maintenance'])->middleware('throttle:10,1');
            Route::get('wallet', [Admin\WalletController::class, 'index'])->name('wallet');
            Route::post('wallet/recharge', [Admin\WalletController::class, 'recharge'])->middleware('throttle:10,1');
            Route::post('wallet/bills/{invoice}/check', [Admin\WalletController::class, 'check'])->middleware('throttle:20,1');
            Route::get('wallet/bills/{invoice}/status', [Admin\WalletController::class, 'status'])->middleware('throttle:60,1');
            Route::get('wallet/bills/{invoice}/pdf', [Admin\WalletController::class, 'pdf']);
            Route::put('wallet/alert', [Admin\WalletController::class, 'alertAmount']);
            Route::get('whatsapp', [Admin\WhatsAppController::class, 'index'])->name('whatsapp');
            Route::put('whatsapp', [Admin\WhatsAppController::class, 'update']);
            Route::post('whatsapp/check', [Admin\WhatsAppController::class, 'check'])->middleware('throttle:20,1');
            Route::post('whatsapp/test', [Admin\WhatsAppController::class, 'testMessage'])->middleware('throttle:10,1');
            Route::get('settings', [Admin\SettingsController::class, 'index'])->name('settings');
            Route::put('settings', [Admin\SettingsController::class, 'update']);
            Route::post('settings/dnd', [Admin\SettingsController::class, 'addDnd']);
            Route::post('settings/holidays', [Admin\SettingsController::class, 'addHoliday']);
            Route::delete('settings/holidays/{holiday}', [Admin\SettingsController::class, 'removeHoliday']);
        });

        // Partners, money, website
        Route::get('partners', [Admin\PartnerController::class, 'index'])->name('partners');
        Route::post('partners', [Admin\PartnerController::class, 'store']);
        Route::put('partners/{partner}', [Admin\PartnerController::class, 'update']);
        Route::post('partners/{partner}/logins', [Admin\PartnerController::class, 'addLogin']);
        Route::put('partners/logins/{user}', [Admin\PartnerController::class, 'updateLogin']);
        Route::get('partners/export', [Admin\PartnerController::class, 'export'])->middleware('throttle:10,1');

        Route::get('holidays', [Admin\HolidayController::class, 'index'])->name('holidays');
        Route::get('holidays/export', [Admin\HolidayController::class, 'export']);
        Route::put('holidays/weekly-off', [Admin\HolidayController::class, 'weeklyOff']);
        Route::post('holidays', [Admin\HolidayController::class, 'store']);
        Route::delete('holidays/{holiday}', [Admin\HolidayController::class, 'destroy']);

        Route::get('remittances', [Admin\PartnerMoneyController::class, 'remittances'])->name('remittances');
        Route::get('remittances/export', [Admin\PartnerMoneyController::class, 'exportRemittances']);
        Route::put('remittances/{remittance}', [Admin\PartnerMoneyController::class, 'decideRemittance']);
        Route::get('remittances/{remittance}/slip', [Admin\PartnerMoneyController::class, 'remittanceSlip']);
        Route::get('tds', [Admin\PartnerMoneyController::class, 'tds'])->name('tds');
        Route::get('tds/export', [Admin\PartnerMoneyController::class, 'exportTds']);
        Route::put('tds/{certificate}', [Admin\PartnerMoneyController::class, 'decideTds']);
        Route::get('tds/{certificate}/file', [Admin\PartnerMoneyController::class, 'tdsFile']);
        Route::get('papers', [Admin\AccountPaperController::class, 'index'])->name('papers');
        Route::get('papers/export', [Admin\AccountPaperController::class, 'export']);
        Route::post('papers', [Admin\AccountPaperController::class, 'store']);

        Route::get('payroll/export', [Admin\PayrollController::class, 'export']);
        Route::put('payroll/payslips/{payslip}', [Admin\PayrollController::class, 'saveDeductions'])->whereNumber('payslip');
        Route::get('payroll', [Admin\PayrollController::class, 'index'])->name('payroll');
        Route::put('payroll/profiles/{user}', [Admin\PayrollController::class, 'saveProfile']);
        Route::post('payroll/advances/{user}', [Admin\PayrollController::class, 'addAdvance']);
        Route::post('payroll/generate', [Admin\PayrollController::class, 'generate']);
        Route::post('payroll/payslips/{payslip}/paid', [Admin\PayrollController::class, 'markPaid']);
        Route::get('payroll/remittance', [Admin\PayrollController::class, 'remittance']);

        Route::get('invoices', [Admin\InvoiceController::class, 'index'])->name('invoices');
        Route::post('invoices', [Admin\InvoiceController::class, 'store']);
        Route::get('invoices/{invoice}', [Admin\InvoiceController::class, 'show']);
        Route::post('invoices/{invoice}/paid', [Admin\InvoiceController::class, 'markPaid']);

        Route::post('documents', [DocumentController::class, 'store']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);

        Route::get('training', [TrainingController::class, 'index'])->name('training');
        Route::post('training', [TrainingController::class, 'store'])->middleware('throttle:30,1');
        Route::put('training/{training}', [TrainingController::class, 'update']);
        Route::delete('training/{training}', [TrainingController::class, 'destroy']);
        Route::post('training/{training}/files', [TrainingController::class, 'addFile'])->middleware('throttle:30,1');
        Route::delete('training/{training}/files/{file}', [TrainingController::class, 'removeFile']);

        Route::get('adverts', [Admin\AdvertController::class, 'index'])->name('adverts');
        Route::post('adverts', [Admin\AdvertController::class, 'store'])->middleware('throttle:20,1');
        Route::put('adverts/{advert}', [Admin\AdvertController::class, 'update']);
        Route::delete('adverts/{advert}', [Admin\AdvertController::class, 'destroy']);

        Route::get('website', [Admin\SiteController::class, 'index'])->name('website');
        Route::post('website/pages', [Admin\SiteController::class, 'savePage']);

        Route::get('tickets', [TicketController::class, 'index'])->name('tickets');
        Route::get('tickets/export', [TicketController::class, 'export'])->middleware('throttle:10,1');
        Route::put('tickets/{ticket}', [TicketController::class, 'update']);
        Route::get('chat', [ChatController::class, 'index'])->name('chat');
        Route::get('chat/contacts', [ChatController::class, 'contactsJson']);
        Route::get('chat/{user}', [ChatController::class, 'thread']);
        Route::post('chat/{user}', [ChatController::class, 'send'])->middleware('throttle:60,1');
        Route::get('leaves', [LeaveController::class, 'index'])->name('leaves');
        Route::put('leaves/{leave}', [LeaveController::class, 'decide']);
        Route::get('notices', [NoticeController::class, 'index'])->name('notices');
        Route::post('notices', [NoticeController::class, 'store']);
        Route::delete('notices/{notice}', [NoticeController::class, 'destroy']);
        Route::get('video-calls', [VideoCallController::class, 'index'])->name('video-calls');
        Route::get('video-calls/{call}/recording', [VideoCallController::class, 'recording']);
    });

/* Partner portal: a client company's own campaigns, calls, tickets and bills. */
Route::middleware(['auth', 'role:partner'])
    ->prefix('partner')
    ->name('partner.')
    ->group(function () {
        Route::get('/', [Partner\PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('calls', [Partner\PortalController::class, 'calls'])->name('calls');
        Route::get('calls/{call}/recording', [Partner\PortalController::class, 'recording']);
        Route::get('tickets', [TicketController::class, 'index'])->name('tickets');
        Route::post('tickets', [TicketController::class, 'store']);
        Route::get('tickets/export', [TicketController::class, 'export'])->middleware('throttle:10,1');
        Route::get('campaigns', [Partner\CampaignController::class, 'index'])->name('campaigns');
        Route::post('campaigns', [Partner\CampaignController::class, 'store']);
        Route::get('campaigns/{campaign}', [Partner\CampaignController::class, 'show']);
        Route::put('campaigns/{campaign}', [Partner\CampaignController::class, 'update']);
        Route::put('campaigns/{campaign}/scripts/{language}', [Partner\CampaignController::class, 'saveScript']);
        Route::get('leads', [Partner\LeadController::class, 'index'])->name('leads');
        Route::get('leads/template', [Partner\LeadController::class, 'template']);
        Route::post('leads/upload', [Partner\LeadController::class, 'upload'])->middleware('throttle:20,1');
        Route::post('leads/transfer', [Partner\LeadController::class, 'transfer']);
        Route::get('reports/leads/{direction}', [Partner\ReportController::class, 'leads'])->whereIn('direction', ['out', 'in']);
        Route::get('reports/leads/{direction}/export', [Partner\ReportController::class, 'exportLeads'])->whereIn('direction', [
            'out',
            'in',
        ]);
        Route::get('reports/quality', [Partner\ReportController::class, 'quality']);
        Route::get('reports/quality/export', [Partner\ReportController::class, 'exportQuality']);
        Route::get('reports/productivity', [Partner\ReportController::class, 'productivity']);
        Route::get('reports/productivity/export', [Partner\ReportController::class, 'exportProductivity']);
        Route::get('reports/attendance', [Partner\ReportController::class, 'attendance']);
        Route::get('reports/attendance/export', [Partner\ReportController::class, 'exportAttendance']);
        Route::post('calls/{call}/score', [Partner\ReportController::class, 'score']);
        Route::get('remittances', [Partner\MoneyController::class, 'remittances'])->name('remittances');
        Route::post('remittances', [Partner\MoneyController::class, 'storeRemittance']);
        Route::get('remittances/{remittance}/slip', [Partner\MoneyController::class, 'remittanceSlip']);
        Route::get('tds', [Partner\MoneyController::class, 'tds'])->name('tds');
        Route::post('tds', [Partner\MoneyController::class, 'storeTds']);
        Route::get('tds/{certificate}/file', [Partner\MoneyController::class, 'tdsFile']);
        Route::get('leaves', [Partner\LeaveController::class, 'index'])->name('leaves');
        Route::put('leaves/{leave}', [Partner\LeaveController::class, 'decide'])->whereNumber('leave');
        Route::get('alerts', [AlertController::class, 'index'])->name('alerts');
        // Connect: chat and group chat with the partner's agents, training videos
        Route::get('chat', [ChatController::class, 'index'])->name('chat');
        Route::get('chat/contacts', [ChatController::class, 'contactsJson']);
        Route::post('chat/groups', [ChatGroupController::class, 'store']);
        Route::put('chat/groups/{group}', [ChatGroupController::class, 'update']);
        Route::delete('chat/groups/{group}', [ChatGroupController::class, 'destroy']);
        Route::get('chat/{user}', [ChatController::class, 'thread']);
        Route::post('chat/{user}', [ChatController::class, 'send'])->middleware('throttle:60,1');
        Route::get('videos', [TrainingVideoController::class, 'index'])->name('videos');
        Route::post('videos', [TrainingVideoController::class, 'store'])->middleware('throttle:20,1');
        Route::put('videos/{video}', [TrainingVideoController::class, 'update']);
        Route::delete('videos/{video}', [TrainingVideoController::class, 'destroy']);
        Route::get('billing', [Partner\PortalController::class, 'billing'])->name('billing');
        Route::get('invoices/{invoice}', [Admin\InvoiceController::class, 'show']);
    });

/* Video calls between agents, managers and partners: the browsers ask these while a call rings or runs. */
Route::middleware(['auth', 'role:tenant'])
    ->prefix('video')
    ->group(function () {
        Route::get('config', [VideoCallController::class, 'config']);
        Route::get('incoming', [VideoCallController::class, 'incoming']);
        Route::post('start/{user}', [VideoCallController::class, 'start'])->middleware('throttle:20,1');
        Route::get('{call}', [VideoCallController::class, 'status']);
        Route::post('{call}/answer', [VideoCallController::class, 'answer']);
        Route::post('{call}/end', [VideoCallController::class, 'end']);
        Route::post('{call}/chunk', [VideoCallController::class, 'recordChunk']);
    });

/* Shared by roles (each controller checks who may see what). */
Route::middleware('auth')->group(function () {
    Route::get('/payslips/{payslip}', [Admin\PayrollController::class, 'slip']);
    Route::get('/salary-statement/{user}/{year?}', [SalaryStatementController::class, 'show'])->whereNumber('year');
    Route::get('/documents/{document}', [DocumentController::class, 'download']);
});
Route::middleware(['auth', 'role:tenant'])->group(function () {
    Route::get('/group-chat/{group}', [ChatGroupController::class, 'thread']);
    Route::post('/group-chat/{group}', [ChatGroupController::class, 'send'])->middleware('throttle:60,1');
    // Group video calls (LiveKit)
    Route::post('/group-video', [GroupCallController::class, 'start'])->middleware('throttle:20,1');
    Route::post('/group-video/{call}/join', [GroupCallController::class, 'join'])->middleware('throttle:30,1');
    Route::post('/group-video/{call}/seen', [GroupCallController::class, 'seen']);
    Route::post('/group-video/{call}/leave', [GroupCallController::class, 'leave']);
    Route::post('/group-video/{call}/decline', [GroupCallController::class, 'decline']);
    // Notifications on the phone when the app is closed
    Route::get('/push/key', [PushController::class, 'key']);
    Route::post('/push', [PushController::class, 'store'])->middleware('throttle:30,1');
    Route::delete('/push', [PushController::class, 'destroy']);
    // A call recording in another language
    Route::post('/call-voices/{call}', [CallVoiceController::class, 'ask'])->middleware('throttle:20,1');
    Route::get('/call-voices/{call}', [CallVoiceController::class, 'price']);
    Route::get('/call-voices/{call}/{language}', [CallVoiceController::class, 'show'])->middleware('throttle:60,1');
    Route::get('/call-voices/{call}/{language}/audio', [CallVoiceController::class, 'audio']);
    Route::get('/training-files/{file}', [TrainingController::class, 'file']);
    Route::get('/training-videos/{video}', [TrainingVideoController::class, 'file']);
    Route::get('/adverts/{advert}', [Admin\AdvertController::class, 'file']);
    Route::get('/photos/{user}', [Agent\ProfileController::class, 'showPhoto']);
});

/* Public website of an Admin + "join us" form (no login). */
Route::get('/site/{code}/{slug?}', [PublicSiteController::class, 'show'])->where(['code' => '[a-z0-9]+', 'slug' => '[a-z0-9-]+']);
Route::post('/site/{code}/join', [PublicSiteController::class, 'join'])->middleware('throttle:10,1');

/* Agents: the mobile app (PWA). */
Route::middleware(['auth', 'role:agent', 'agent.presence'])
    ->prefix('agent')
    ->name('agent.')
    ->group(function () {
        Route::get('/', [Agent\HomeController::class, 'index'])->name('home');
        Route::get('live', [Agent\HomeController::class, 'live'])->name('live');
        Route::get('live/agents', [Agent\LiveCallController::class, 'agents']);
        Route::post('live/{call}/hold', [Agent\LiveCallController::class, 'hold'])->middleware('throttle:60,1');
        Route::post('live/{call}/resume', [Agent\LiveCallController::class, 'resume'])->middleware('throttle:60,1');
        Route::post('live/{call}/transfer', [Agent\LiveCallController::class, 'transfer'])->middleware('throttle:30,1');
        Route::post('status', [Agent\HomeController::class, 'status']);
        Route::post('language', [Agent\HomeController::class, 'language']);
        Route::get('calls', [Agent\HomeController::class, 'calls'])->name('calls');
        Route::get('leads/{lead}', [Agent\LeadController::class, 'show'])->name('leads.show');
        Route::post('leads/{lead}/outcome', [Agent\LeadController::class, 'outcome']);
        Route::post('leads/{lead}/call', [Agent\LeadController::class, 'call']);
        Route::get('incoming', [Agent\HomeController::class, 'incoming'])->name('incoming');
        Route::get('campaigns', [Agent\CampaignController::class, 'index'])->name('campaigns');
        Route::get('campaigns/{campaign}/script/{language}', [Agent\CampaignController::class, 'download']);
        Route::get('training', [TrainingController::class, 'mine'])->name('training');
        Route::get('profile', [Agent\ProfileController::class, 'show'])->name('profile');
        Route::post('profile/photo', [Agent\ProfileController::class, 'photo'])->middleware('throttle:20,1');
        Route::get('attendance', [Agent\AttendanceController::class, 'index'])->name('attendance');
        Route::get('videos', [TrainingVideoController::class, 'index'])->name('videos');
        Route::get('alerts', [AlertController::class, 'index'])->name('alerts');
        Route::get('salary', [Agent\AccountsController::class, 'index'])->name('salary');
        Route::get('chat', [ChatController::class, 'index'])->name('chat');
        Route::get('chat/contacts', [ChatController::class, 'contactsJson']);
        Route::get('chat/{user}', [ChatController::class, 'thread']);
        Route::post('chat/{user}', [ChatController::class, 'send'])->middleware('throttle:60,1');
        Route::get('leave', [LeaveController::class, 'index'])->name('leave');
        Route::post('leave', [LeaveController::class, 'store']);
        Route::post('leave/{leave}/cancel', [LeaveController::class, 'cancel']);
        Route::get('notices', [NoticeController::class, 'index'])->name('notices');
    });

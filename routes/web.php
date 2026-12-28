<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\MicrosoftAuthController;
use App\Http\Controllers\DeliveryProjectIssueController;
use App\Http\Controllers\DeliveryProjectWricefController;
use App\Http\Controllers\DeliveryProjectStakeholderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StagingTicketController;
use App\Http\Controllers\DeliveryProjectController;
use App\Http\Controllers\DeliveryProjectCostController;
use App\Http\Controllers\DeliveryProjectUpdateController;
use App\Http\Controllers\DeliveryProjectPlanningController;
use App\Http\Controllers\DeliveryProjectGanttController;
use App\Http\Controllers\DeliveryDynamicPhaseController;
use App\Http\Controllers\ActivityStageController;
use App\Http\Controllers\ActivityManagementController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\DeliveryProjectDataController;
use App\Http\Controllers\DeliveryProjectStageManagementController;
use App\Http\Controllers\DeliveryProjectPlanningExportController;
use App\Http\Controllers\DeliveryProjectPlanningImportController;
use App\Http\Controllers\DeliveryProjectPlanningResetController;
use App\Http\Controllers\DeliveryProjectRiskController;
use App\Http\Controllers\DeliveryProjectPaymentTermController;
use App\Http\Controllers\DeliveryProjectContractLineItemController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\TicketViewController;
use App\Http\Controllers\ConsultantWorkloadController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketMessageController;
use App\Http\Controllers\PasswordSetupController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\LoginLogController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AdminJobController;
use App\Http\Controllers\AdminBackupController;
use App\Http\Controllers\AdminNotificationSoundController;
use App\Http\Controllers\TicketMigrationController;
use App\Http\Controllers\SlaController;
use App\Http\Middleware\CheckAuthToken;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\MenuController;

// ==================== ROOT REDIRECT ====================
Route::get('/', function () {
    return session('auth_token')
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

// ==================== PUBLIC ROUTES ====================

require __DIR__ . '/career.php';

Route::prefix('api/auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/2fa/verify', [AuthController::class, 'verifyTwoFactor'])->middleware('throttle:5,1');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
});

// Login page
Route::get('/auth/login', [AuthController::class, 'showLogin'])->name('login');
Route::get('/auth/2fa/verify', [AuthController::class, 'showTwoFactorChallenge'])->name('2fa.verify');
// Login dengan Microsoft (opsi tambahan; diaktifkan EC Administrator di Settings > Security).
Route::get('/auth/microsoft', [\App\Http\Controllers\MicrosoftAuthController::class, 'redirect'])->name('microsoft.redirect')->middleware('throttle:20,1');
Route::get('/auth/microsoft/callback', [\App\Http\Controllers\MicrosoftAuthController::class, 'callback'])->name('microsoft.callback')->middleware('throttle:30,1');

// ==================== PASSWORD SETUP & RESET (public - tidak perlu auth) ====================
// Halaman "Cek email Anda" - tampil setelah setup akun baru atau forgot password
Route::get('/verify-email', [PasswordSetupController::class, 'showCheckEmail'])->name('password-setup.check-email');
// Halaman form atur/reset password - dari link di email
Route::get('/change-password', [PasswordSetupController::class, 'showChangePassword'])->name('password-setup.change');
// Proses submit password baru
Route::post('/change-password', [PasswordSetupController::class, 'submitChangePassword'])->name('password-setup.submit');
// Forgot password - halaman form input email
Route::get('/forgot-password', [PasswordSetupController::class, 'showForgotPassword'])->name('password-setup.forgot');
// Forgot password - proses kirim email reset
// throttle: tanpa batas, siapa pun bisa membanjiri satu karyawan dengan email reset dan menghabiskan kuota mailbox pengirim.
Route::post('/forgot-password', [PasswordSetupController::class, 'submitForgotPassword'])->name('password-setup.forgot.submit')->middleware('throttle:5,1');

// ==================== ACCOMMODATION: balasan penerima email (public - tanpa login) ====================
// Tautan Approve/Reject di email Accommodation. Token acak di URL adalah satu-satunya kunci, jadi
// throttle dan halaman GET yang tidak mengubah apa pun (pemindai email boleh membukanya).
Route::get('/accommodation/reply/{token}', [\App\Http\Controllers\AccommodationDecisionController::class, 'show'])
    ->name('accommodation.reply')->middleware('throttle:30,1');
Route::post('/accommodation/reply/{token}', [\App\Http\Controllers\AccommodationDecisionController::class, 'decide'])
    ->name('accommodation.reply.decide')->middleware('throttle:10,1');

// NOTE: /auth/login (POST) sudah didefinisikan di prefix group 'api/auth' di atas.
// Route standalone ini dihapus untuk menghindari duplikasi.

// Logout routes
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/logout', function () {
    return redirect()->route('login')->with('info', 'Please use logout button');
})->name('logout.redirect');

// ==================== PROTECTED ROUTES ====================

Route::middleware(CheckAuthToken::class)->group(function () {
    
    // Auth verification
    Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');

    // ==================== DASHBOARD ROUTES ====================
    
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('menu:dashboard');
    Route::get('/coming-soon', function (\Illuminate\Http\Request $request) {
        $feature = $request->query('feature', 'Feature');
        return view('coming-soon', compact('feature'));
    })->name('coming-soon');

    // ==================== EXPORT TEMPLATES ====================
    // Template pilihan kolom untuk tombol Export (pribadi per karyawan). Tanpa
    // middleware menu: izin export dicek di endpoint export tiap list.
    Route::get('/export-templates/{type}', [\App\Http\Controllers\ExportTemplateController::class, 'index'])->name('export-templates.index')->where('type', '[a-z_]+');
    Route::post('/export-templates/{type}', [\App\Http\Controllers\ExportTemplateController::class, 'store'])->name('export-templates.store')->where('type', '[a-z_]+');
    Route::post('/export-templates/{id}/delete', [\App\Http\Controllers\ExportTemplateController::class, 'destroy'])->name('export-templates.destroy')->whereNumber('id');

    // ==================== LIST COLUMN SETTINGS ====================
    // Kolom yang tampil di tabel list (pribadi per karyawan). Hanya tampilan; tanpa
    // middleware menu karena tiap list sudah dijaga middleware halamannya sendiri.
    // POST (bukan PUT): verb non-standar diblokir WAF di production.
    Route::get('/list-columns/{list}', [\App\Http\Controllers\ListColumnController::class, 'show'])->name('list-columns.show')->where('list', '[a-z_]+');
    Route::post('/list-columns/{list}', [\App\Http\Controllers\ListColumnController::class, 'update'])->name('list-columns.update')->where('list', '[a-z_]+');
    // Template kolom (personal saja, tidak ada Global).
    Route::post('/list-columns/{list}/templates', [\App\Http\Controllers\ListColumnController::class, 'storeTemplate'])->name('list-columns.templates.store')->where('list', '[a-z_]+');
    Route::post('/list-columns/template/{id}/delete', [\App\Http\Controllers\ListColumnController::class, 'destroyTemplate'])->name('list-columns.templates.destroy')->whereNumber('id');

    // ==================== AI ASSISTANT ====================
    Route::get('/ai-assistant',[\App\Http\Controllers\AiAssistantController::class, 'index'])->name('ai-assistant')->middleware('menu:ai-assistant');
    Route::post('/ai-assistant/chat', [\App\Http\Controllers\AiAssistantController::class, 'chat'])->name('ai-assistant.chat')->middleware('menu:ai-assistant');
    // Riwayat percakapan (arsip DB, per-employee - lihat AiAssistantController::
    // conversations()) - inilah yang membuat history tetap muncul lintas
    // device/browser selama login sebagai employee yang sama, bukan cuma
    // tersimpan di sessionStorage device itu saja. Hapus memakai POST, bukan
    // DELETE: verb DELETE diblokir edge/WAF di production (sama seperti AI Research).
    Route::get('/ai-assistant/conversations', [\App\Http\Controllers\AiAssistantController::class, 'conversations'])->name('ai-assistant.conversations')->middleware('menu:ai-assistant');
    Route::get('/ai-assistant/conversations/{conversation}', [\App\Http\Controllers\AiAssistantController::class, 'conversation'])->name('ai-assistant.conversation')->middleware('menu:ai-assistant');
    Route::post('/ai-assistant/conversations/{conversation}/delete', [\App\Http\Controllers\AiAssistantController::class, 'destroyConversation'])->name('ai-assistant.conversation.delete')->middleware('menu:ai-assistant');

    // ==================== WORD REPORT GENERATOR ====================
    // Menu slug 'word-report-generator' didaftarkan lewat migration
    // add_word_report_generator_menu -- otomatis ikut `php artisan migrate`,
    // tidak perlu command seeder terpisah.
    // Halaman uji coba sementara - bukan UI final, cuma form upload + poll status.
    Route::get('/reports/generate', [\App\Http\Controllers\ReportGeneratorController::class, 'index'])->name('reports.generate.page')->middleware('menu:word-report-generator');
    Route::get('/reports/templates', [\App\Http\Controllers\ReportGeneratorController::class, 'templates'])->name('reports.templates')->middleware('menu:word-report-generator');
    Route::get('/reports/history', [\App\Http\Controllers\ReportGeneratorController::class, 'history'])->name('reports.history')->middleware('menu:word-report-generator');
    Route::post('/reports/generate', [\App\Http\Controllers\ReportGeneratorController::class, 'generate'])->name('reports.generate')->middleware('menu:word-report-generator');
    Route::get('/reports/{report}/status', [\App\Http\Controllers\ReportGeneratorController::class, 'status'])->name('reports.status')->middleware('menu:word-report-generator');
    Route::post('/reports/{report}/answer', [\App\Http\Controllers\ReportGeneratorController::class, 'answer'])->name('reports.answer')->middleware('menu:word-report-generator');
    Route::post('/reports/{report}/retry', [\App\Http\Controllers\ReportGeneratorController::class, 'retry'])->name('reports.retry')->middleware('menu:word-report-generator');
    Route::get('/reports/{report}/download/{type}', [\App\Http\Controllers\ReportGeneratorController::class, 'download'])->name('reports.download')->middleware('menu:word-report-generator');
    Route::get('/reports/{report}/preview/{type}', [\App\Http\Controllers\ReportGeneratorController::class, 'preview'])->name('reports.preview')->middleware('menu:word-report-generator');

    // ==================== AI RESEARCH (pencarian eksternal) ====================
    Route::get('/ai-research', [\App\Http\Controllers\AiResearchController::class, 'index'])->name('ai-research')->middleware('menu:ai-research');
    Route::post('/ai-research/chat', [\App\Http\Controllers\AiResearchController::class, 'chat'])->name('ai-research.chat')->middleware('menu:ai-research');
    // Riwayat percakapan (arsip DB). Hapus memakai POST, bukan DELETE:
    // verb DELETE diblokir edge/WAF di production.
    Route::get('/ai-research/conversations', [\App\Http\Controllers\AiResearchController::class, 'conversations'])->name('ai-research.conversations')->middleware('menu:ai-research');
    Route::get('/ai-research/conversations/{conversation}', [\App\Http\Controllers\AiResearchController::class, 'conversation'])->name('ai-research.conversation')->middleware('menu:ai-research');
    Route::post('/ai-research/conversations/{conversation}/delete', [\App\Http\Controllers\AiResearchController::class, 'destroyConversation'])->name('ai-research.conversation.delete')->middleware('menu:ai-research');
    // Ubah teks jawaban assistant jadi file .docx yang bisa diunduh - assistant
    // sendiri tidak punya alat untuk membuat/melampirkan file, jadi konversinya
    // dilakukan di sini saat user menekan tombol Download.
    Route::post('/ai-research/export-docx', [\App\Http\Controllers\AiResearchController::class, 'exportDocx'])->name('ai-research.export-docx')->middleware('menu:ai-research');

    // My Signature: tanda tangan milik sendiri di master data (hanya pemiliknya).
    Route::prefix('my-signature')->name('my-signature.')->group(function () {
        $c = \App\Http\Controllers\MySignatureController::class;
        // Tiap aksi punya izinnya sendiri (My Profile > Basic Data > ... Signature).
        $p = 'menu:my-profile.section.basic_data.signature.';
        Route::get('/', [$c, 'status'])->name('status')->middleware($p . 'view');
        Route::get('/image', [$c, 'image'])->name('image')->middleware($p . 'view');
        Route::view('/manage', 'my-signature.index')->name('page')->middleware($p . 'view');
        // Create untuk tanda tangan pertama, Update untuk mengganti: dibedakan di controller.
        Route::post('/', [$c, 'upload'])->name('upload')->middleware(['menu:my-profile.section.basic_data.signature.create,my-profile.section.basic_data.signature.update', 'throttle:30,1']);
        Route::post('/delete', [$c, 'delete'])->name('delete')->middleware([$p . 'delete', 'throttle:30,1']);
    });

    // ==================== CALENDAR ====================
    Route::prefix('calendar')->name('calendar.')->group(function () {
        Route::get('/', [CalendarController::class, 'index'])->name('index');
        Route::get('/events', [CalendarController::class, 'events'])->name('events')->middleware('menu:calendar.events');
        Route::get('/timesheets', [CalendarController::class, 'timesheets'])->name('timesheets')->middleware('menu:calendar.timesheets');
        Route::get('/claim-mandays', [CalendarController::class, 'claimMandays'])->name('claim-mandays')->middleware('menu:calendar.claim-mandays');

        // Timesheet Review: tinjau, koreksi, export form timesheet project (POST untuk ubah data, sesuai pola WAF)
        Route::prefix('timesheet-review')->name('timesheet-review.')->group(function () {
            $c = \App\Http\Controllers\TimesheetReviewController::class;
            // Halaman terbuka untuk pemegang izin tab Project atau tab Support; tiap tab memeriksa izinnya sendiri.
            Route::get('/', [$c, 'index'])->name('index')->middleware('menu:calendar.timesheet-review,calendar.timesheet-review.support');

            // Tab Support: controller terpisah, izin sendiri (View/Create/Edit/Delete, Export, Sign, Settings)
            Route::prefix('support')->name('support.')->middleware('menu:calendar.timesheet-review.support')->group(function () {
                $s = \App\Http\Controllers\TimesheetReviewSupportController::class;
                Route::get('/summary', [$s, 'summary'])->name('summary');
                Route::get('/data', [$s, 'data'])->name('data');
                Route::get('/employee-search', [$s, 'employeeSearch'])->name('employee-search');
                Route::get('/tickets', [$s, 'tickets'])->name('tickets');
                Route::post('/entry', [$s, 'saveEntry'])->name('entry.save')->middleware('throttle:60,1');
                Route::post('/entry/{id}/delete', [$s, 'deleteEntry'])->whereNumber('id')->name('entry.delete')->middleware('throttle:60,1');
                Route::post('/settings', [$s, 'saveSettings'])->name('settings');
                Route::post('/signature', [$s, 'generateSignature'])->name('signature.generate')->middleware('throttle:60,1');
                Route::post('/signature/delete', [$s, 'removeSignature'])->name('signature.delete')->middleware('throttle:60,1');
                Route::get('/export/excel', [$s, 'exportExcel'])->name('export.excel');
                Route::get('/export/pdf', [$s, 'exportPdf'])->name('export.pdf');
            });

            Route::middleware('menu:calendar.timesheet-review')->group(function () use ($c) {
            Route::get('/summary', [$c, 'summary'])->name('summary');
            Route::get('/projects', [$c, 'projects'])->name('projects');
            Route::get('/members', [$c, 'members'])->name('members');
            Route::get('/data', [$c, 'data'])->name('data');
            Route::get('/employee-search', [$c, 'employeeSearch'])->name('employee-search');
            Route::post('/entry', [$c, 'saveEntry'])->name('entry.save');
            Route::post('/entries/bulk', [$c, 'saveEntries'])->name('entries.bulk');
            Route::post('/entry/{id}/delete', [$c, 'deleteEntry'])->name('entry.delete')->whereNumber('id');
            Route::post('/entry/{id}/gps/delete', [$c, 'removeGps'])->name('entry.gps.delete')->whereNumber('id');
            Route::post('/entry/{id}/gps/restore', [$c, 'restoreGps'])->name('entry.gps.restore')->whereNumber('id');
            Route::post('/gps/restore-all', [$c, 'restoreAllGps'])->name('gps.restore-all')->middleware('throttle:30,1');
            Route::post('/gps/delete-all', [$c, 'removeAllGps'])->name('gps.delete-all')->middleware('throttle:30,1');
            Route::post('/settings', [$c, 'saveSettings'])->name('settings');
            Route::post('/signature', [$c, 'generateSignature'])->name('signature.generate')->middleware('throttle:60,1');
            Route::post('/signature/delete', [$c, 'removeSignature'])->name('signature.delete')->middleware('throttle:60,1');
            Route::get('/export/excel', [$c, 'exportExcel'])->name('export.excel');
            Route::get('/export/pdf', [$c, 'exportPdf'])->name('export.pdf');
            });
        });
    });

    // ==================== REPORTING ====================
    Route::get('/reporting',                  [\App\Http\Controllers\ReportingController::class, 'index'])->name('reporting')->middleware('menu:reporting.validation');
    Route::get('/reporting/export-excel',     [\App\Http\Controllers\ReportingController::class, 'exportExcel'])->name('reporting.export')->middleware('menu:reporting.export-excel');
    Route::get('/reporting/md-recap',         [\App\Http\Controllers\ReportingController::class, 'mdRecapIndex'])->name('reporting.md-recap')->middleware('menu:reporting.md-recap');
    Route::get('/reporting/md-recap/export',           [\App\Http\Controllers\ReportingController::class, 'exportMdRecap'])->name('reporting.md-recap.export')->middleware('menu:reporting.md-recap');
    Route::get('/reporting/md-recap/export-summary',   [\App\Http\Controllers\ReportingController::class, 'exportMdRecapSummary'])->name('reporting.md-recap.export-summary')->middleware('menu:reporting.md-recap');
    Route::get('/reporting/resolution-days/export',    [\App\Http\Controllers\ReportingController::class, 'exportResolutionDays'])->name('reporting.resolution-days.export')->middleware('menu:reporting.resolution-days');
    Route::get('/reporting/collection-outlook',        [\App\Http\Controllers\ReportingController::class, 'collectionOutlookIndex'])->name('reporting.collection-outlook')->middleware('menu:reporting.collection-outlook');
    Route::get('/reporting/collection-outlook/export', [\App\Http\Controllers\ReportingController::class, 'exportCollectionOutlook'])->name('reporting.collection-outlook.export')->middleware('menu:reporting.collection-outlook');
    Route::get('/reporting/collection-outlook-support',        [\App\Http\Controllers\ReportingController::class, 'collectionOutlookSupportIndex'])->name('reporting.collection-outlook-support')->middleware('menu:reporting.collection-outlook-support');
    Route::get('/reporting/collection-outlook-support/export', [\App\Http\Controllers\ReportingController::class, 'exportCollectionOutlookSupport'])->name('reporting.collection-outlook-support.export')->middleware('menu:reporting.collection-outlook-support');
    Route::get('/reporting/ticketing-overview',        [\App\Http\Controllers\ReportingController::class, 'ticketingOverviewIndex'])->name('reporting.ticketing-overview')->middleware('menu:reporting.ticketing-overview');
    Route::get('/reporting/ticket-by-module',           [\App\Http\Controllers\ReportingController::class, 'ticketByModuleIndex'])->name('reporting.ticket-by-module')->middleware('menu:reporting.ticket-by-module');
    Route::get('/reporting/log-shifting',               [\App\Http\Controllers\ReportingController::class, 'logShiftingIndex'])->name('reporting.log-shifting')->middleware('menu:reporting.log-shifting');
    Route::get('/reporting/log-shifting/export',        [\App\Http\Controllers\ReportingController::class, 'exportLogShifting'])->name('reporting.log-shifting.export')->middleware('menu:reporting.log-shifting');
    Route::get('/reporting/weekly-consolidation',        [\App\Http\Controllers\WeeklyConsolidationController::class, 'index'])->name('reporting.weekly-consolidation')->middleware('menu:reporting.weekly-consolidation');
    Route::get('/reporting/weekly-consolidation/{id}/export', [\App\Http\Controllers\WeeklyConsolidationController::class, 'export'])->name('reporting.weekly-consolidation.export')->middleware('menu:reporting.weekly-consolidation');
    Route::get('/reporting/ticket-by-module/export',    [\App\Http\Controllers\ReportingController::class, 'exportTicketByModule'])->name('reporting.ticket-by-module.export')->middleware('menu:reporting.ticket-by-module');
    Route::get('/reporting/resolution-days',             [\App\Http\Controllers\ReportingController::class, 'resolutionDaysIndex'])->name('reporting.resolution-days')->middleware('menu:reporting.resolution-days');
    Route::get('/reporting/consultant-assignment',        [\App\Http\Controllers\ReportingController::class, 'consultantAssignmentIndex'])->name('reporting.consultant-assignment')->middleware('menu:reporting.consultant-assignment');
    Route::get('/reporting/consultant-assignment/export', [\App\Http\Controllers\ReportingController::class, 'exportConsultantAssignment'])->name('reporting.consultant-assignment.export')->middleware('menu:reporting.consultant-assignment');
    Route::get('/reporting/diagram-report',              [\App\Http\Controllers\ReportingController::class, 'diagramReportIndex'])->name('reporting.diagram-report')->middleware('menu:reporting.diagram-report');
    Route::get('/reporting/resource-timeline',            [\App\Http\Controllers\ResourceTimelineController::class, 'index'])->name('reporting.resource-timeline')->middleware('menu:reporting.resource-timeline');
    Route::get('/reporting/customer-md',                  [\App\Http\Controllers\ReportingController::class, 'customerMdIndex'])->name('reporting.customer-md')->middleware('menu:reporting.customer-md');
    Route::get('/reporting/customer-md/export',           [\App\Http\Controllers\ReportingController::class, 'exportCustomerMd'])->name('reporting.customer-md.export')->middleware('menu:reporting.customer-md');

    // ==================== MASTER ====================
    Route::prefix('master')->name('master.')->group(function () {
        // Employee Signatures: izin dipisah per aksi (Menu Access).
        Route::prefix('signatures')->name('signatures.')->middleware('menu:master.employee-signature')->group(function () {
            $c = \App\Http\Controllers\EmployeeSignatureController::class;
            Route::get('/', [$c, 'index'])->name('index');
            Route::get('/list', [$c, 'list'])->name('list');
            Route::get('/image/{id}', [$c, 'image'])->whereNumber('id')->name('image');
            Route::post('/match', [$c, 'match'])->name('match')->middleware('menu:master.employee-signature.bulk');
            Route::post('/upload', [$c, 'upload'])->name('upload')->middleware(['menu:master.employee-signature.upload', 'throttle:60,1']);
            Route::post('/bulk-upload', [$c, 'upload'])->name('bulk-upload')->middleware(['menu:master.employee-signature.bulk', 'throttle:240,1']);
            Route::post('/delete', [$c, 'delete'])->name('delete')->middleware(['menu:master.employee-signature.delete', 'throttle:60,1']);
        });

        // Employee routes
        Route::prefix('employee')->name('employee.')->group(function () {
            Route::get('/', [EmployeeController::class, 'index'])->name('index')->middleware('menu:master.employee');
            Route::get('/export', [EmployeeController::class, 'exportToExcel'])->name('export')->middleware('menu:master.employee');
            Route::get('/{id}/orangehrm', [\App\Http\Controllers\OrangeHrmProfileController::class, 'show'])
                ->whereNumber('id')->name('orangehrm')->middleware('menu:master.employee');
            Route::get('/{id}/orangehrm/{section}/{index}', [\App\Http\Controllers\OrangeHrmProfileController::class, 'download'])
                ->whereNumber(['id', 'index'])->name('orangehrm.download')->middleware('menu:master.employee');
            Route::get('/{id}', [EmployeeController::class, 'show'])->name('detail')->middleware('menu:master.employee');
            // Tanda tangan karyawan: status dan hapus oleh HR (izin Basic Data dicek di controller).
            Route::middleware('menu:master.employee')->group(function () {
                $c = \App\Http\Controllers\MySignatureController::class;
                Route::get('/{id}/signature', [$c, 'employeeStatus'])->whereNumber('id')->name('signature.status');
                Route::get('/{id}/signature/image', [$c, 'employeeImage'])->whereNumber('id')->name('signature.image');
                Route::post('/{id}/signature/delete', [$c, 'employeeDelete'])->whereNumber('id')->name('signature.delete')->middleware('throttle:30,1');
            });
        });
        
        // Customer routes
        Route::prefix('customer')->name('customer.')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])->name('index')->middleware('menu:master.customer');
            Route::get('/grouping', [CustomerController::class, 'grouping'])->name('grouping')->middleware('menu:master.customer');
            // Wajib sebelum `/{id}` agar "export" tidak tertangkap sebagai {id}.
            Route::get('/export', [CustomerController::class, 'export'])->name('export')->middleware(['menu:master.customer', 'menu:master.customer.export']);
            Route::get('/{id}', [CustomerController::class, 'show'])->name('detail')->middleware('menu:master.customer');
        });
    });

    // ==================== ACCOMMODATION ====================
    Route::get('/accommodation', [\App\Http\Controllers\AccommodationController::class, 'page'])
        ->name('accommodation.index')
        ->middleware('menu:accommodation');
    Route::get('/accommodation/{id}', [\App\Http\Controllers\AccommodationController::class, 'detail'])
        ->name('accommodation.show')->whereNumber('id')
        ->middleware('menu:accommodation');

    // ==================== FINANCIAL ====================
    
    // ==================== HR & GENERAL ====================
    Route::prefix('hr-general')->name('hr-general.')->group(function () {
        Route::get('/leave-permit', [\App\Http\Controllers\HR\LeavePermitController::class, 'index'])
            ->name('leave-permit')
            ->middleware('menu:hr_general.leave_permit');

        // Leave & Permit Settings: the advance-notice policy and the two-step approval. Edit box of the Master Leave Type tab.
        Route::middleware('menu.can:hr_general.leave_permit.tab-types,edit')->prefix('leave-permit/settings')->name('leave-permit.settings.')->group(function () {
            Route::get('/', [\App\Http\Controllers\HR\LeavePermitSettingController::class, 'edit'])->name('edit');
            Route::post('/update', [\App\Http\Controllers\HR\LeavePermitSettingController::class, 'update'])->name('update');
            Route::post('/steps/sync', [\App\Http\Controllers\HR\LeavePermitSettingController::class, 'syncSteps'])->name('steps.sync');
        });
    });
    Route::get('/financial', function () {
        return view('financial.financial', ['user' => session('user')]);
    })->name('financial')->middleware('menu:financial');

    // ==================== BUSINESS ====================
    Route::get('/business', function () {
        return view('business.business', ['user' => session('user')]);
    })->name('business')->middleware('menu:business');

    // ==================== DELIVERY SUPPORT ====================
    Route::prefix('delivery')->name('delivery.')->group(function () {
        // Support/Ticket Management
        Route::get('/support', function () {
            $user = session('user');
            return view('delivery.support.index', ['user' => $user]);
        })->name('support.index')->middleware('menu:delivery.support');
    });

    // ==================== RPMO ====================
    Route::get('/rpmo', function () {
        return view('rpmo.rpmo', ['user' => session('user')]);
    })->name('rpmo')->middleware('menu:rpmo.overview');

    // Period Management (RPMO + Heads + Admin)
    Route::get('/rpmo/periods', [\App\Http\Controllers\PeriodManagementController::class, 'index'])
         ->name('rpmo.periods.index')->middleware('menu:rpmo.periods');

    // ==================== LEGAL ====================
    // The old Legal dashboard is gone: each Legal sub menu has its own Dashboard tab. The address (and the route name, which the menu
    // registry still points to) now leads to Legal Basis.
    Route::redirect('/legal', '/legal/basis')->name('legal');

    // ==================== ADMIN ====================
    Route::prefix('admin')->name('admin.')->group(function () {
        // Microsoft 365 Identity: shared credentials for "Login with Microsoft" plus the directory sync.
        $m365 = \App\Http\Controllers\Microsoft365IdentityController::class;
        Route::get('/microsoft-365', [$m365, 'index'])->name('microsoft-365.index')->middleware('menu:control-center.microsoft-365');
        foreach (['credentials' => 'credentials', 'test' => 'test', 'settings' => 'update', 'preview' => 'preview', 'activate' => 'activate', 'sync' => 'sync', 'pause' => 'pause'] as $uri => $method) {
            Route::post('/microsoft-365/' . $uri, [$m365, $method])->name('microsoft-365.' . ($uri === 'settings' ? 'update' : $uri))->middleware('menu:control-center.microsoft-365');
        }

        Route::prefix('announcements')->name('announcements.')->middleware('menu:control-center.announcements')->group(function () {
            $controller = \App\Http\Controllers\Admin\AnnouncementController::class;
            Route::get('/', [$controller, 'index'])->name('index');
            Route::post('/', [$controller, 'store'])->name('store')->middleware('menu.can:control-center.announcements,create');
            Route::put('/{announcement}', [$controller, 'update'])->whereNumber('announcement')->name('update')->middleware('menu.can:control-center.announcements,edit');
            Route::delete('/{announcement}', [$controller, 'destroy'])->whereNumber('announcement')->name('destroy')->middleware('menu.can:control-center.announcements,delete');
        });
        Route::get('/', function () {
            return view('admin.index');
        })->name('index')->middleware('menu:control-center.overview');
        Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('activity-log')->middleware('menu:control-center.activity-log');
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log')->middleware('menu:control-center.audit-log');
        Route::get('/login-log', [LoginLogController::class, 'index'])->name('login-log')->middleware('menu:control-center.login-log');
        Route::get('/security-center', [\App\Http\Controllers\SecurityCenterController::class, 'index'])->name('security-center')->middleware('menu:control-center.security');
        Route::prefix('user-guide')->name('user-guide.')->middleware('menu:control-center.user-guide')->group(function () {
            $c = \App\Http\Controllers\UserGuideAdminController::class;
            Route::get('/', [$c, 'index'])->name('index');
            Route::get('/create', [$c, 'create'])->name('create');
            Route::post('/', [$c, 'store'])->name('store');
            Route::post('/preview', [$c, 'preview'])->name('preview');
            Route::get('/{key}', [$c, 'edit'])->name('edit')->where('key', '[a-z0-9\-]+');
            Route::put('/{key}', [$c, 'update'])->name('update')->where('key', '[a-z0-9\-]+');
            Route::delete('/{key}', [$c, 'destroy'])->name('destroy')->where('key', '[a-z0-9\-]+');
        });
        Route::get('/sessions', [AdminSessionController::class, 'page'])->name('sessions')->middleware('menu:control-center.sessions');
        Route::get('/failed-jobs', [AdminJobController::class, 'page'])->name('failed-jobs')->middleware('menu:control-center.failed-jobs');
        Route::get('/schedule-monitor', [\App\Http\Controllers\ScheduleMonitorController::class, 'page'])->name('schedule-monitor')->middleware('menu:control-center.schedule-monitor');
        Route::get('/backup', [AdminBackupController::class, 'page'])->name('backup')->middleware('menu:control-center.backup');
        Route::get('/backup/download/{filename}', [AdminBackupController::class, 'downloadBackup'])->name('backup.download');
        Route::get('/export/employees', [AdminBackupController::class, 'exportEmployees'])->name('export.employees');
        Route::get('/export/customers', [AdminBackupController::class, 'exportCustomers'])->name('export.customers');
        Route::get('/export/tickets',   [AdminBackupController::class, 'exportTickets'])->name('export.tickets');
        Route::get('/import/template/employees', [AdminBackupController::class, 'templateEmployees'])->name('import.template.employees');
        Route::get('/import/template/customers', [AdminBackupController::class, 'templateCustomers'])->name('import.template.customers');
        Route::get('/import/template/tickets',   [AdminBackupController::class, 'templateTickets'])->name('import.template.tickets');
        Route::get('/import/template/resolution-days',    [AdminBackupController::class, 'templateResolutionDays'])->name('import.template.resolution-days');
        Route::get('/import/template/timesheet',           [AdminBackupController::class, 'templateTimesheet'])->name('import.template.timesheet');
        Route::get('/import/template/customer-contacts',   [AdminBackupController::class, 'templateCustomerContacts'])->name('import.template.customer-contacts');
        Route::get('/import/template/delivery-support',       [AdminBackupController::class, 'templateDeliverySupport'])->name('import.template.delivery-support');
        Route::get('/import/template/employee-qualification', [AdminBackupController::class, 'templateEmployeeQualification'])->name('import.template.employee-qualification');
        Route::post('/import/employees', [AdminBackupController::class, 'importEmployees'])->name('import.employees');
        Route::post('/import/customers', [AdminBackupController::class, 'importCustomers'])->name('import.customers');
        Route::post('/import/tickets',   [AdminBackupController::class, 'importTickets'])->name('import.tickets');
        Route::post('/import/resolution-days', [AdminBackupController::class, 'importResolutionDays'])->name('import.resolution-days');
        Route::post('/import/timesheet',       [AdminBackupController::class, 'importTimesheet'])->name('import.timesheet');
        Route::get('/export/tickets/zip', [TicketMigrationController::class, 'exportZip'])->name('export.tickets.zip');
        Route::get('/sounds', [AdminNotificationSoundController::class, 'index'])->name('sounds')->middleware('menu:control-center.sounds');
        Route::post('/sounds', [AdminNotificationSoundController::class, 'store'])->name('sounds.store');
        Route::delete('/sounds/{id}', [AdminNotificationSoundController::class, 'destroy'])->name('sounds.destroy');

        // Integrasi WhatsApp (Fonnte) ke grup helpdesk.
        Route::prefix('whatsapp-settings')->middleware('menu:control-center.whatsapp')->group(function () {
            $c = \App\Http\Controllers\WhatsappSettingsController::class;
            Route::get('/', [$c, 'index'])->name('whatsapp-settings');
            Route::post('/', [$c, 'update'])->name('whatsapp-settings.update');
            Route::post('/device', [$c, 'device'])->name('whatsapp-settings.device')->middleware('throttle:whatsapp-device');
            Route::post('/groups', [$c, 'groups'])->name('whatsapp-settings.groups')->middleware('throttle:whatsapp-groups');
            Route::post('/test', [$c, 'test'])->name('whatsapp-settings.test')->middleware('throttle:whatsapp-test');
            Route::get('/card-preview', [$c, 'cardPreview'])->name('whatsapp-settings.card-preview')->middleware('throttle:whatsapp-card');
            Route::post('/messages/{id}/retry', [$c, 'retry'])->name('whatsapp-settings.retry')->whereNumber('id');
            Route::post('/messages/retry-failed', [$c, 'retryAll'])->name('whatsapp-settings.retry-all');
        });

        // Model AI yang dipakai kedua asisten - dipegang super admin.
        Route::get('/ai-settings', [\App\Http\Controllers\AiSettingsController::class, 'index'])->name('ai-settings')->middleware('menu:control-center.ai-settings');
        Route::post('/ai-settings', [\App\Http\Controllers\AiSettingsController::class, 'update'])->name('ai-settings.update')->middleware('menu:control-center.ai-settings');

        // Pemakaian token + estimasi sisa saldo AI - dipegang super admin.
        Route::get('/ai-usage', [\App\Http\Controllers\AiUsageController::class, 'index'])->name('ai-usage')->middleware('menu:control-center.ai-usage');
        Route::post('/ai-usage/balance', [\App\Http\Controllers\AiUsageController::class, 'saveBalance'])->name('ai-usage.balance')->middleware('menu:control-center.ai-usage');

        // Tema musiman default untuk semua user (dashboard) + halaman login - dipegang super admin.
        Route::get('/seasonal-theme', [\App\Http\Controllers\SeasonalThemeSettingsController::class, 'index'])->name('seasonal-theme')->middleware('menu:control-center.seasonal-theme');
        Route::post('/seasonal-theme', [\App\Http\Controllers\SeasonalThemeSettingsController::class, 'update'])->name('seasonal-theme.update')->middleware('menu:control-center.seasonal-theme');
        Route::post('/seasonal-theme/upload-sound', [\App\Http\Controllers\SeasonalThemeSettingsController::class, 'uploadSound'])->name('seasonal-theme.upload-sound')->middleware('menu:control-center.seasonal-theme');

        // Role mana yang wajib 2FA - admin-configurable, dibaca EnforceTwoFactorForAdmins.
        Route::get('/two-factor-enforcement', [\App\Http\Controllers\TwoFactorEnforcementSettingsController::class, 'index'])->name('two-factor-enforcement')->middleware('menu:control-center.two-factor-enforcement');
        Route::post('/two-factor-enforcement', [\App\Http\Controllers\TwoFactorEnforcementSettingsController::class, 'update'])->name('two-factor-enforcement.update')->middleware('menu:control-center.two-factor-enforcement');

    });

    // ==================== USER GUIDE ====================
    // User Guide: semua pengguna yang masuk; isi disaring di server menurut izin menu (lihat UserGuideController).
    Route::get('/user-guide', [\App\Http\Controllers\UserGuideController::class, 'index'])->name('user-guide.index');
    Route::get('/user-guide/pdf', [\App\Http\Controllers\UserGuideController::class, 'pdf'])->name('user-guide.pdf')->middleware('throttle:20,1');

    // ==================== SLA ====================
    Route::get('/sla/config', [SlaController::class, 'configPage'])->name('sla.config')->middleware('menu:sla.config');
    Route::get('/sla/report', [SlaController::class, 'reportPage'])->name('sla.report')->middleware('menu:sla.report');
    Route::get('/admin/sla/tickets/{id}/pdf',     [SlaController::class, 'downloadTicketPdf'])->name('sla.ticket.pdf');
    Route::get('/admin/sla/tickets/{id}/log-pdf', [SlaController::class, 'downloadLogPdf'])->name('sla.ticket.log-pdf');

    // ==================== SETTINGS ====================
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::post('/preferences', [SettingsController::class, 'updatePreferences'])->name('preferences');
        Route::post('/reset', [SettingsController::class, 'resetPreferences'])->name('reset');
        Route::prefix('ecoslip-integration')->name('ecoslip.')->group(function () {
            $controller = \App\Http\Controllers\EcoSlipIntegrationController::class;
            Route::get('/', [$controller, 'index'])->name('index');
            Route::post('/', [$controller, 'save'])->name('save')->middleware('throttle:10,1');
            Route::post('/test', [$controller, 'test'])->name('test')->middleware('throttle:5,1');
            Route::post('/events/{event}/retry', [$controller, 'retry'])->whereNumber('event')
                ->name('retry')->middleware('throttle:10,1');
        });

        // Akun Microsoft (Security). Hapus/lepas memakai POST, bukan DELETE: verb DELETE diblokir WAF di production.
        Route::get('/microsoft/connect', [\App\Http\Controllers\MicrosoftAuthController::class, 'connect'])->name('microsoft.connect')->middleware('throttle:20,1');
        Route::post('/microsoft/disconnect', [\App\Http\Controllers\MicrosoftAuthController::class, 'disconnect'])->name('microsoft.disconnect')->middleware('throttle:10,1');
        Route::post('/microsoft/config', [\App\Http\Controllers\MicrosoftAuthController::class, 'saveConfig'])->name('microsoft.config')->middleware('throttle:10,1');

        Route::prefix('2fa')->name('2fa.')->group(function () {
            Route::post('/enable', [\App\Http\Controllers\TwoFactorController::class, 'enable'])->name('enable');
            Route::post('/confirm', [\App\Http\Controllers\TwoFactorController::class, 'confirm'])->name('confirm')->middleware('throttle:5,1');
            Route::post('/disable', [\App\Http\Controllers\TwoFactorController::class, 'disable'])->name('disable')->middleware('throttle:5,1');
            Route::post('/regenerate-recovery-codes', [\App\Http\Controllers\TwoFactorController::class, 'regenerateRecoveryCodes'])->name('regenerate-recovery-codes')->middleware('throttle:5,1');
        });
    });

    // ==================== PROJECT DELIVERY ROUTES ====================

    // Project routes (CRUD)
    // CATATAN: keyed-array middleware pada Route::resource() TIDAK per-method -
    // Laravel menerapkan semua nilainya ke setiap route resource. Jadi begitu
    // tiap aksi butuh izin berbeda, route-nya harus didaftarkan eksplisit.
    // `projects/create` wajib didaftarkan sebelum `projects/{project}` agar
    // "create" tidak tertangkap sebagai parameter {project}.
    Route::get('/projects/create', [DeliveryProjectController::class, 'create'])->name('projects.create')->middleware('menu:delivery-project.add-new');
    Route::post('/projects', [DeliveryProjectController::class, 'store'])->name('projects.store')->middleware('menu:delivery-project.add-new');
    // Import Excel: izin sama dengan Add New. Didaftarkan sebelum projects/{project}.
    Route::get('/projects/import-template', [\App\Http\Controllers\DeliveryProjectImportController::class, 'template'])->name('projects.import.template')->middleware('menu:delivery-project.add-new');
    Route::post('/projects/import', [\App\Http\Controllers\DeliveryProjectImportController::class, 'import'])->name('projects.import')->middleware('menu:delivery-project.add-new');
    Route::delete('/projects/{project}', [DeliveryProjectController::class, 'destroy'])->name('projects.destroy')->middleware('menu:delivery-project.delete-project');
    Route::post('/projects/{project}/delete', [DeliveryProjectController::class, 'destroy'])->name('projects.destroy.post')->middleware('menu:delivery-project.delete-project');

    // Close / Reopen project (manual). Close mengunci project jadi read-only;
    // Reopen membukanya lagi. Keduanya butuh izin delivery-project.close-project.
    Route::post('/projects/{project}/close',  [DeliveryProjectController::class, 'close'])->name('projects.close')->middleware('menu:delivery-project.close-project');
    Route::post('/projects/{project}/reopen', [DeliveryProjectController::class, 'reopen'])->name('projects.reopen')->middleware('menu:delivery-project.close-project');

    // Export daftar project ke Excel. Wajib didaftarkan sebelum
    // `projects/{project}` agar "export" tidak tertangkap sebagai {project}.
    // Izinnya sama dengan halaman list - isinya memang data list yang sama.
    Route::get('/projects/export', [DeliveryProjectController::class, 'export'])->name('projects.export')->middleware('menu:delivery.project');
    // Export revenue seluruh project. Revenue/cost = data Delivery Information
    // → butuh izin lihat Delivery Information juga.
    Route::get('/projects/export-revenue', [DeliveryProjectController::class, 'exportRevenue'])
        ->name('projects.exportRevenue')
        ->middleware(['menu:delivery.project', 'menu:delivery-project.delivery-info.view']);
    // Export global TOP ber-Invoice No (semua project). Data TOP → butuh izin
    // lihat Delivery Information juga, sama seperti endpoint TOP per project.
    Route::get('/projects/payment-terms/export-invoiced', [DeliveryProjectPaymentTermController::class, 'exportInvoiced'])
        ->name('projects.paymentTerms.exportInvoiced')
        ->middleware(['menu:delivery.project', 'menu:delivery-project.delivery-info.view']);

    Route::get('/projects', [DeliveryProjectController::class, 'index'])->name('projects.index')->middleware('menu:delivery.project');
    Route::get('/projects/{project}', [DeliveryProjectController::class, 'show'])->name('projects.show')->middleware('menu:delivery.project');

    // Write endpoints per section - dipetakan ke function menu section-nya masing-masing
    // supaya sebuah role bisa dibatasi hanya boleh mengedit section tertentu.
    //
    // Konvensi slug: <modul>.<section>.<aksi>
    //   .view   → endpoint baca section (GET)
    //   .edit   → mengubah record yang sudah ada (PATCH/PUT)
    //   .manage → menambah & menghapus record (POST/DELETE)
    // Section yang hanya punya form (General/Delivery Data/Location) tidak punya
    // `.manage` karena memang tidak ada aksi tambah/hapus di dalamnya.
    Route::middleware(['menu:delivery-project.general.edit', 'project.editable'])->group(function () {
        Route::patch('/projects/{project}/general-info', [DeliveryProjectController::class, 'updateGeneralInfo'])->name('projects.updateGeneralInfo');
        Route::patch('/projects/{project}/update-field', [DeliveryProjectController::class, 'updateField'])->name('projects.updateField');
    });

    Route::middleware(['menu:delivery-project.location.edit', 'project.editable'])->group(function () {
        Route::patch('/projects/{project}/location-info', [DeliveryProjectController::class, 'updateLocationInfo'])->name('projects.updateLocationInfo');
    });

    // Folder OneDrive project dianggap bagian dari section Documents.
    Route::middleware(['menu:delivery-project.documents.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/generate-folder', [DeliveryProjectController::class, 'generateFolder'])->name('projects.generateFolder');
        Route::delete('/projects/{project}/folder', [DeliveryProjectController::class, 'deleteFolder'])->name('projects.deleteFolder');
        Route::post('/projects/{project}/folder/delete', [DeliveryProjectController::class, 'deleteFolder'])->name('projects.deleteFolder.post');
    });

    // Delivery Information & Delivery Data - dua section terpisah sekarang.
    Route::middleware(['menu:delivery-project.delivery-info.edit', 'project.editable'])->group(function () {
        Route::patch('/projects/{project}/delivery-info', [DeliveryProjectController::class, 'updateDeliveryInfo'])->name('projects.updateDeliveryInfo');
        Route::patch('/projects/{project}/financial-info', [DeliveryProjectController::class, 'updateFinancialInfo'])->name('projects.updateFinancialInfo');
        // Ubah termin TOP yang sudah ada
        Route::put('/projects/{project}/payment-terms/{term}', [DeliveryProjectPaymentTermController::class, 'update'])->name('projects.paymentTerms.update');
        // Mode penagihan TOP (% dari Revenue ↔ Line Item) & ubah Contract Line Item
        Route::post('/projects/{project}/top-mode', [DeliveryProjectPaymentTermController::class, 'updateMode'])->name('projects.topMode.update');
        Route::post('/projects/{project}/contract-line-items/{lineItem}', [DeliveryProjectContractLineItemController::class, 'update'])->name('projects.contractLineItems.update');
    });

    Route::middleware(['menu:delivery-project.delivery-data.edit', 'project.editable'])->group(function () {
        Route::patch('/projects/{project}/delivery-data', [DeliveryProjectController::class, 'updateDeliveryData'])->name('projects.updateDeliveryData');
    });

    // Tambah/hapus termin TOP (Term Of Payment) - tampil di dalam section Delivery Information.
    Route::middleware(['menu:delivery-project.delivery-info.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/payment-terms',        [DeliveryProjectPaymentTermController::class, 'store'])->name('projects.paymentTerms.store');
        Route::delete('/projects/{project}/payment-terms/{term}',[DeliveryProjectPaymentTermController::class, 'destroy'])->name('projects.paymentTerms.destroy');
        Route::post('/projects/{project}/payment-terms/{term}/delete',[DeliveryProjectPaymentTermController::class, 'destroy'])->name('projects.paymentTerms.destroy.post');
        // Contract Line Item (mode TOP Line Item) - tambah/hapus & generate termin berulang
        Route::post('/projects/{project}/contract-line-items', [DeliveryProjectContractLineItemController::class, 'store'])->name('projects.contractLineItems.store');
        Route::post('/projects/{project}/contract-line-items/{lineItem}/delete', [DeliveryProjectContractLineItemController::class, 'destroy'])->name('projects.contractLineItems.destroy');
        Route::post('/projects/{project}/contract-line-items/{lineItem}/generate-schedule', [DeliveryProjectContractLineItemController::class, 'generateSchedule'])->name('projects.contractLineItems.generateSchedule');
    });

    // Term of Payment (TOP) Plan - read-only
    Route::get('/projects/{project}/payment-terms',         [DeliveryProjectPaymentTermController::class, 'index'])->name('projects.paymentTerms.index')->middleware('menu:delivery-project.delivery-info.view');
    Route::get('/projects/{project}/payment-terms/export',  [DeliveryProjectPaymentTermController::class, 'export'])->name('projects.paymentTerms.export')->middleware('menu:delivery-project.delivery-info.view');

    // Risk Register routes
    //
    // Pakai `menu.owner:` (bukan `menu:`) - Project Owner dari project ybs boleh
    // isi/edit/hapus risk meski role-nya tidak punya slug risk.*. Grant ini
    // TIDAK lintas project: hanya berlaku di project tempat ia jadi owner.
    // Lock project closed (`project.editable`) tetap berlaku untuk semua.
    Route::get('/projects/{project}/risks',          [DeliveryProjectRiskController::class, 'index'])->name('projects.risks.index')->middleware('menu.owner:delivery-project.risk.view');
    Route::middleware(['menu.owner:delivery-project.risk.edit', 'project.editable'])->group(function () {
        Route::put('/projects/{project}/risks/{risk}',   [DeliveryProjectRiskController::class, 'update'])->name('projects.risks.update');
    });
    Route::middleware(['menu.owner:delivery-project.risk.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/risks',         [DeliveryProjectRiskController::class, 'store'])->name('projects.risks.store');
        Route::delete('/projects/{project}/risks/{risk}',[DeliveryProjectRiskController::class, 'destroy'])->name('projects.risks.destroy');
        Route::post('/projects/{project}/risks/{risk}/delete',[DeliveryProjectRiskController::class, 'destroy'])->name('projects.risks.destroy.post');
    });

    // Plan Cost routes
    Route::middleware('menu:delivery-project.plan-cost.view')->group(function () {
        Route::get('/projects/{project}/costs',                                  [DeliveryProjectCostController::class, 'index'])->name('projects.costs.index');
        Route::get('/projects/{project}/costs/export',                           [DeliveryProjectCostController::class, 'export'])->name('projects.costs.export');
        Route::get('/projects/{project}/costs/monthly',                          [DeliveryProjectCostController::class, 'monthly'])->name('projects.costs.monthly');
        Route::get('/projects/{project}/costs/{cost}/items',                     [DeliveryProjectCostController::class, 'indexItems'])->name('projects.costs.items.index');
        Route::get('/projects/{project}/costs/{cost}/releases',                  [DeliveryProjectCostController::class, 'indexReleases'])->name('projects.costs.releases.index');
    });
    Route::middleware(['menu:delivery-project.plan-cost.edit', 'project.editable'])->group(function () {
        Route::put('/projects/{project}/costs/{cost}',                           [DeliveryProjectCostController::class, 'update'])->name('projects.costs.update');
        Route::put('/projects/{project}/costs/{cost}/items/{item}',              [DeliveryProjectCostController::class, 'updateItem'])->name('projects.costs.items.update');
        // Total release item (langkah 1 modal "Atur Release Cost")
        Route::put('/projects/{project}/costs/{cost}/release',                   [DeliveryProjectCostController::class, 'updateRelease'])->name('projects.costs.release.update');
    });
    Route::middleware(['menu:delivery-project.plan-cost.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/costs',                                 [DeliveryProjectCostController::class, 'store'])->name('projects.costs.store');
        Route::post('/projects/{project}/costs/init',                            [DeliveryProjectCostController::class, 'init'])->name('projects.costs.init');
        Route::delete('/projects/{project}/costs/{cost}',                        [DeliveryProjectCostController::class, 'destroy'])->name('projects.costs.destroy');
        Route::post('/projects/{project}/costs/{cost}/delete',                    [DeliveryProjectCostController::class, 'destroy'])->name('projects.costs.destroy.post');
        // Cost item (expense line-items) routes
        Route::post('/projects/{project}/costs/{cost}/items',                    [DeliveryProjectCostController::class, 'storeItem'])->name('projects.costs.items.store');
        Route::delete('/projects/{project}/costs/{cost}/items/{item}',           [DeliveryProjectCostController::class, 'destroyItem'])->name('projects.costs.items.destroy');
        Route::post('/projects/{project}/costs/{cost}/items/{item}/delete',       [DeliveryProjectCostController::class, 'destroyItem'])->name('projects.costs.items.destroy.post');
        // Jadwal release bulanan (langkah 2 modal "Atur Release Cost")
        Route::post('/projects/{project}/costs/{cost}/releases',                 [DeliveryProjectCostController::class, 'storeRelease'])->name('projects.costs.releases.store');
        Route::delete('/projects/{project}/costs/{cost}/releases/{schedule}',    [DeliveryProjectCostController::class, 'destroyRelease'])->name('projects.costs.releases.destroy');
        Route::post('/projects/{project}/costs/{cost}/releases/{schedule}/delete', [DeliveryProjectCostController::class, 'destroyRelease'])->name('projects.costs.releases.destroy.post');
    });

    // Document management routes
    Route::middleware(['menu:delivery-project.documents.edit', 'project.editable'])->group(function () {
        Route::patch('/project/documents/{document}', [DeliveryProjectController::class, 'updateDocument'])->name('project.documents.update');
        // Rename folder dokumen tambahan (folder standar tidak bisa di-rename).
        Route::patch('/projects/{project}/document-folders/{folder}', [DeliveryProjectController::class, 'updateDocumentFolder'])->name('project.documentFolders.update');
    });
    Route::middleware(['menu:delivery-project.documents.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/documents', [DeliveryProjectController::class, 'storeDocument'])->name('project.documents.store');
        Route::post('/projects/{project}/documents/upload', [DeliveryProjectController::class, 'uploadDocument'])->name('project.documents.upload');
        Route::post('/projects/{project}/documents/create-upload-session', [DeliveryProjectController::class, 'createDocumentUploadSession'])->name('project.documents.create-upload-session');
        Route::post('/projects/{project}/documents/finalize-upload', [DeliveryProjectController::class, 'finalizeDocumentUpload'])->name('project.documents.finalize-upload');
        Route::delete('/project/documents/{document}', [DeliveryProjectController::class, 'destroyDocument'])->name('project.documents.destroy');
        Route::post('/project/documents/{document}/delete', [DeliveryProjectController::class, 'destroyDocument'])->name('project.documents.destroy.post');
        // Folder dokumen tambahan: tambah (nomor otomatis 11, 12, ...) & hapus (harus kosong).
        Route::post('/projects/{project}/document-folders', [DeliveryProjectController::class, 'storeDocumentFolder'])->name('project.documentFolders.store');
        Route::delete('/projects/{project}/document-folders/{folder}', [DeliveryProjectController::class, 'destroyDocumentFolder'])->name('project.documentFolders.destroy');
        Route::post('/projects/{project}/document-folders/{folder}/delete', [DeliveryProjectController::class, 'destroyDocumentFolder'])->name('project.documentFolders.destroy.post');
    });

    // Team member management routes
    Route::get('/projects/{project}/team-members', [DeliveryProjectController::class, 'getTeamMembers'])->name('projects.team.index')->middleware('menu:delivery-project.team.view');
    Route::middleware(['menu:delivery-project.team.edit', 'project.editable'])->group(function () {
        // Baris pivot diidentifikasi lewat ID-nya (bukan employee_id) karena
        // anggota vendor tidak punya entri di master employee.
        Route::put('/projects/{project}/team-rows/{row}', [DeliveryProjectController::class, 'updateTeamRow'])->name('projects.team.update');
    });
    Route::middleware(['menu:delivery-project.team.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/team-members', [DeliveryProjectController::class, 'storeTeamMember'])->name('projects.team.store');
    });
    // Hapus anggota tim punya slug sendiri (`...team.delete`), terpisah dari
    // `...team.manage` yang kini hanya berarti "boleh menambah".
    Route::middleware(['menu:delivery-project.team.delete', 'project.editable'])->group(function () {
        // Per baris pivot - satu-satunya cara menghapus anggota vendor, yang
        // tidak punya employee_id.
        Route::delete('/projects/{project}/team-rows/{row}', [DeliveryProjectController::class, 'destroyTeamRow'])->name('projects.team.rows.destroy');
        Route::post('/projects/{project}/team-rows/{row}/delete', [DeliveryProjectController::class, 'destroyTeamRow'])->name('projects.team.rows.destroy.post');

        Route::delete('/projects/{project}/team-members/{employee}', [DeliveryProjectController::class, 'destroyTeamMember'])->name('projects.team.destroy');
        Route::post('/projects/{project}/team-members/{employee}/delete', [DeliveryProjectController::class, 'destroyTeamMember'])->name('projects.team.destroy.post');
    });

    // Project updates/issues routes
    Route::get('/project-updates/{project_update}/edit', [DeliveryProjectUpdateController::class, 'edit'])->name('project.updates.edit')->middleware('menu:delivery-project.issue-log.view');
    Route::middleware(['menu:delivery-project.issue-log.edit', 'project.editable'])->group(function () {
        Route::patch('/project-updates/{project_update}', [DeliveryProjectUpdateController::class, 'update'])->name('project.updates.update');
    });
    Route::middleware(['menu:delivery-project.issue-log.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/updates', [DeliveryProjectUpdateController::class, 'store'])->name('project.updates.store');
        Route::delete('/project-updates/{project_update}', [DeliveryProjectUpdateController::class, 'destroy'])->name('project.updates.destroy');
        Route::post('/project-updates/{project_update}/delete', [DeliveryProjectUpdateController::class, 'destroy'])->name('project.updates.destroy.post');
    });

    // API routes for regions/cities
    Route::get('/api/regions', [DeliveryProjectController::class, 'getRegions'])->name('api.regions');
    Route::get('/api/cities', [DeliveryProjectController::class, 'getCities'])->name('api.cities');

    // Issues routes (global pages). Dulu tanpa izin sama sekali; kini butuh menu
    // Delivery › Project. Project Manager lolos untuk project-nya sendiri dan
    // daftar /issues disaring ke project-nya (lihat ProjectManagerAccess).
    Route::get('/issues', [DeliveryProjectIssueController::class, 'index'])->name('issues.index')->middleware('menu:delivery.project');
    Route::get('/issues/{project}', [DeliveryProjectIssueController::class, 'show'])->name('issues.show')->middleware('menu:delivery.project');

    // Project Issue Log routes (AJAX CRUD on the project detail page)
    Route::get('/projects/{project}/issues',           [DeliveryProjectIssueController::class, 'apiIndex'])->name('projects.issues.index')->middleware('menu:delivery-project.issue-log.view');
    Route::middleware(['menu:delivery-project.issue-log.edit', 'project.editable'])->group(function () {
        Route::put('/projects/{project}/issues/{issue}',   [DeliveryProjectIssueController::class, 'update'])->name('projects.issues.update');
    });
    Route::middleware(['menu:delivery-project.issue-log.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/issues',          [DeliveryProjectIssueController::class, 'store'])->name('projects.issues.store');
        Route::delete('/projects/{project}/issues/{issue}',[DeliveryProjectIssueController::class, 'destroy'])->name('projects.issues.destroy');
        Route::post('/projects/{project}/issues/{issue}/delete',[DeliveryProjectIssueController::class, 'destroy'])->name('projects.issues.destroy.post');
    });

    // WRICEF Log routes (AJAX CRUD on the project detail page)
    Route::get('/projects/{project}/wricefs',            [DeliveryProjectWricefController::class, 'apiIndex'])->name('projects.wricefs.index')->middleware('menu:delivery-project.wricef.view');
    Route::middleware(['menu:delivery-project.wricef.edit', 'project.editable'])->group(function () {
        Route::put('/projects/{project}/wricefs/{wricef}', [DeliveryProjectWricefController::class, 'update'])->name('projects.wricefs.update');
    });
    Route::middleware(['menu:delivery-project.wricef.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/wricefs',                  [DeliveryProjectWricefController::class, 'store'])->name('projects.wricefs.store');
        Route::delete('/projects/{project}/wricefs/{wricef}',       [DeliveryProjectWricefController::class, 'destroy'])->name('projects.wricefs.destroy');
        // Verb DELETE diblokir edge/WAF di production - sediakan jalur POST.
        Route::post('/projects/{project}/wricefs/{wricef}/delete',  [DeliveryProjectWricefController::class, 'destroy'])->name('projects.wricefs.destroy.post');
    });

    // Stakeholder Register routes (AJAX CRUD on the project detail page)
    Route::get('/projects/{project}/stakeholders',            [DeliveryProjectStakeholderController::class, 'apiIndex'])->name('projects.stakeholders.index')->middleware('menu:delivery-project.stakeholder.view');
    Route::middleware(['menu:delivery-project.stakeholder.edit', 'project.editable'])->group(function () {
        Route::put('/projects/{project}/stakeholders/{stakeholder}', [DeliveryProjectStakeholderController::class, 'update'])->name('projects.stakeholders.update');
    });
    Route::middleware(['menu:delivery-project.stakeholder.manage', 'project.editable'])->group(function () {
        Route::post('/projects/{project}/stakeholders',                       [DeliveryProjectStakeholderController::class, 'store'])->name('projects.stakeholders.store');
        Route::delete('/projects/{project}/stakeholders/{stakeholder}',       [DeliveryProjectStakeholderController::class, 'destroy'])->name('projects.stakeholders.destroy');
        // Verb DELETE diblokir edge/WAF di production - sediakan jalur POST.
        Route::post('/projects/{project}/stakeholders/{stakeholder}/delete',  [DeliveryProjectStakeholderController::class, 'destroy'])->name('projects.stakeholders.destroy.post');
    });

    // Profile routes
    Route::get('/staging-tickets', [StagingTicketController::class, 'view'])->name('staging.index')->middleware('menu:tickets.staging');
    Route::get('/staging-tickets/rejected', [StagingTicketController::class, 'viewRejected'])->name('staging.rejected');
    Route::get('/staging-email-attachments/{stagingId}', [StagingTicketController::class, 'proxyEmailAttachment'])
        ->name('staging.email-attachment.proxy');
    Route::get('/my-profile', [ProfileController::class, 'myProfile'])->name('profile.my');
    Route::get('/my-profile/photo', [ProfileController::class, 'myPhoto'])->name('profile.photo');
    Route::get('/my-profile/onboarding-progress', [ProfileController::class, 'myOnboardingProgress'])->name('profile.onboarding-progress');
    Route::post('/my-profile/change-password', [ProfileController::class, 'changePassword'])->name('profile.change-password');

    // My Profile → Contract: review and sign my own contract, or approve the contracts forwarded to me. No menu slug:
    // the contract itself (its employee / its approver) decides who may open it (App\Http\Controllers\MyContractController).
    Route::get('/my-profile/contract-approvals', [\App\Http\Controllers\MyContractController::class, 'approvals'])->name('profile.contract-approvals');
    Route::prefix('/my-profile/contracts/{contractId}')->whereNumber('contractId')->name('profile.contracts.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MyContractController::class, 'show'])->name('show');
        Route::get('/file', [\App\Http\Controllers\MyContractController::class, 'file'])->name('file');
        Route::get('/record', [\App\Http\Controllers\MyContractController::class, 'record'])->name('record');
        Route::post('/sign', [\App\Http\Controllers\MyContractController::class, 'sign'])->name('sign')->middleware('throttle:20,1');
        Route::post('/revision', [\App\Http\Controllers\MyContractController::class, 'revision'])->name('revision')->middleware('throttle:20,1');
    });

    // ==================== PROJECT PLANNING ROUTES ====================

    // Planning index - list all projects (Project Manager: hanya project-nya).
    Route::get('/planning', [DeliveryProjectPlanningController::class, 'index'])->name('planning.index')->middleware('menu:delivery.project');

    // Backward compatibility redirect
    Route::redirect('/projects-planning', '/planning')->name('projects-planning.index');

    // Project-specific planning routes
    // Indonesian holidays for date pickers (national + cuti bersama)
    Route::get('/api/holidays', [HolidayController::class, 'index'])->name('holidays.index');

    // Seluruh halaman planning project butuh menu Delivery › Project (dulu
    // beberapa GET di sini terbuka untuk semua login). PM lolos lewat grant
    // per project (ProjectManagerAccess).
    Route::prefix('planning/{project}')->middleware(['menu:delivery.project', 'project.editable'])->name('planning.')->group(function () {

        // Main planning page
        Route::get('/', [DeliveryProjectPlanningController::class, 'show'])->name('show');
        Route::get('/phases-list', [DeliveryProjectPlanningController::class, 'getPhases'])->name('phases-list');

        // Phase Management - baca butuh Planning View, tulis dipecah edit vs manage
        Route::prefix('phases')->name('phases.')->group(function () {
            Route::get('/', [DeliveryDynamicPhaseController::class, 'index'])->name('index')->middleware('menu:delivery-project.planning.view');

            Route::middleware('menu:delivery-project.planning.edit')->group(function () {
                Route::put('/{phase}', [DeliveryDynamicPhaseController::class, 'updatePhase'])->name('update');
                Route::post('/reorder', [DeliveryDynamicPhaseController::class, 'reorderPhases'])->name('reorder');
                Route::post('/{phase}/toggle', [DeliveryDynamicPhaseController::class, 'togglePhaseVisibility'])->name('toggle');
            });

            Route::middleware('menu:delivery-project.planning.manage')->group(function () {
                Route::post('/create-custom', [DeliveryDynamicPhaseController::class, 'createCustomPhase'])->name('create');
                Route::post('/add', [DeliveryDynamicPhaseController::class, 'addPhase'])->name('add');
                Route::delete('/{phase}', [DeliveryDynamicPhaseController::class, 'removePhase'])->name('remove');
                Route::post('/{phase}/delete', [DeliveryDynamicPhaseController::class, 'removePhase'])->name('remove.post');
            });
        });

        // View configuration
        Route::post('/view-config', [DeliveryDynamicPhaseController::class, 'updateViewConfig'])->name('view-config')->middleware('menu:delivery-project.planning.edit');

        // Phase weight info
        Route::get('/phases/{phaseId}/weight-info', [ActivityManagementController::class, 'getPhaseWeightInfo'])->name('phases.weight-info');

        // Activity Management
        Route::prefix('activities')->name('activities.')->group(function () {
            Route::get('/{activity}', [ActivityManagementController::class, 'show'])->name('show');
            Route::get('/{activity}/members', [ActivityManagementController::class, 'getAssignedMembers'])->name('members.index');

            Route::middleware('menu:delivery-project.planning.edit')->group(function () {
                Route::put('/{activity}', [ActivityManagementController::class, 'update'])->name('update');
                Route::put('/{activity}/members/{employee}', [ActivityManagementController::class, 'updateAssignedMember'])->name('members.update');
            });

            Route::middleware('menu:delivery-project.planning.manage')->group(function () {
                Route::post('/', [ActivityManagementController::class, 'store'])->name('store');
                Route::delete('/{activity}', [ActivityManagementController::class, 'destroy'])->name('destroy');
                Route::post('/{activity}/delete', [ActivityManagementController::class, 'destroy'])->name('destroy.post');

                // Activity Member Assignment
                Route::post('/{activity}/members', [ActivityManagementController::class, 'assignMember'])->name('members.store');
                Route::delete('/{activity}/members/{employee}', [ActivityManagementController::class, 'unassignMember'])->name('members.destroy');
                Route::post('/{activity}/members/{employee}/delete', [ActivityManagementController::class, 'unassignMember'])->name('members.destroy.post');
            });
        });

        // Stage Management
        Route::prefix('stages')->name('stages.')->group(function () {
            Route::get('/{stage}', [DeliveryProjectStageManagementController::class, 'show'])->name('show');

            Route::middleware('menu:delivery-project.planning.edit')->group(function () {
                Route::put('/{stage}', [DeliveryProjectStageManagementController::class, 'update'])->name('update');
                Route::post('/{stage}/reorder', [DeliveryProjectStageManagementController::class, 'reorder'])->name('reorder');
            });

            Route::middleware('menu:delivery-project.planning.manage')->group(function () {
                Route::post('/', [DeliveryProjectStageManagementController::class, 'store'])->name('store');
                Route::delete('/{stage}', [DeliveryProjectStageManagementController::class, 'destroy'])->name('destroy');
                Route::post('/{stage}/delete', [DeliveryProjectStageManagementController::class, 'destroy'])->name('destroy.post');
            });
        });

        // Data endpoints
        Route::prefix('data')->name('data.')->group(function () {
            Route::get('/table', [DeliveryProjectDataController::class, 'getTableData'])->name('table');
            Route::get('/gantt', [DeliveryProjectDataController::class, 'getGanttData'])->name('gantt');
            Route::get('/scurve', [DeliveryProjectDataController::class, 'getSCurveData'])->name('scurve');
        });

        // Export routes
        Route::prefix('export')->name('export.')->group(function () {
            Route::get('/planning-pdf', [DeliveryProjectPlanningExportController::class, 'exportPlanningPDF'])->name('planning-pdf');
            Route::get('/table-pdf', [DeliveryProjectPlanningExportController::class, 'exportPlanningPDF'])->name('table-pdf');
            Route::get('/gantt-pdf', [DeliveryProjectPlanningExportController::class, 'exportGanttPDF'])->name('gantt-pdf');
            Route::get('/scurve-pdf', [DeliveryProjectPlanningExportController::class, 'exportSCurvePDF'])->name('scurve-pdf');

            // Excel export routes
            Route::get('/table-excel', [DeliveryProjectPlanningExportController::class, 'exportTableExcel'])->name('table-excel');
            Route::get('/gantt-excel', [DeliveryProjectPlanningExportController::class, 'exportGanttExcel'])->name('gantt-excel');
            Route::get('/scurve-excel', [DeliveryProjectPlanningExportController::class, 'exportSCurveExcel'])->name('scurve-excel');
        });

        // Import routes (bulk migration of the planning structure from CSV)
        Route::prefix('import')->name('import.')->group(function () {
            Route::get('/template', [DeliveryProjectPlanningImportController::class, 'template'])->name('template');
            Route::post('/', [DeliveryProjectPlanningImportController::class, 'import'])->name('store')->middleware('menu:delivery-project.planning.manage');
        });

        // Reset - wipe the whole planning structure (bad import / major restructure).
        // POST rather than DELETE: the production edge blocks the DELETE verb.
        Route::prefix('reset')->name('reset.')->middleware('menu:delivery-project.planning.manage')->group(function () {
            Route::get('/preview', [DeliveryProjectPlanningResetController::class, 'preview'])->name('preview');
            Route::post('/', [DeliveryProjectPlanningResetController::class, 'destroyAll'])->name('destroy-all');
        });
    });

    // BACKWARD COMPATIBILITY
    Route::redirect('/projects/{project}/planning', '/planning/{project}')->name('projects-planning.show');

    // ==================== TICKET ====================
    Route::prefix('ticket')->name('ticket.')->group(function () {
        Route::get('/', [TicketViewController::class, 'index'])->name('index')->middleware('menu:tickets.inbox');
        Route::get('/export', [TicketController::class, 'exportToExcel'])->name('export')->middleware('menu:ticket.export');
        Route::get('/consultant-workload', [ConsultantWorkloadController::class, 'index'])->name('consultant-workload')->middleware('menu:ticket.consultant-workload');
        Route::get('/consultant-workload/{id}/export', [ConsultantWorkloadController::class, 'exportTickets'])->name('consultant-workload.export')->middleware('menu:ticket.consultant-workload');
        Route::get('/task', [TaskController::class, 'index'])->name('task')->middleware('menu:ticket.my-tasks');
        Route::get('/latest-update', [TicketController::class, 'latestUpdate'])->name('latest-update');
        // Ringkasan AI per tiket (SSE). POST karena memicu generate, bukan sekadar baca.
        Route::post('/{id}/ai-summary', [\App\Http\Controllers\AiTicketSummaryController::class, 'stream'])
            ->name('ai-summary')
            ->middleware('menu:tickets.inbox');
        // Tombol "Ask AI" - siapkan/temukan lagi conversation AI Research milik
        // employee ini tentang tiket ini, lalu redirect ke sana. Lihat
        // AiResearchController::openForTicket().
        Route::get('/{id}/ai-research', [\App\Http\Controllers\AiResearchController::class, 'openForTicket'])
            ->name('ai-research')
            ->middleware('menu:tickets.inbox');
        // Tombol "Export Chat" di headbar room chat - unduh percakapan (tanpa internal note) sebagai PDF.
        Route::get('/{id}/export-chat', [TicketMessageController::class, 'exportPdf'])
            ->name('export-chat')
            ->middleware('menu:ticket.export-chat');
        // Buka tiket berdasarkan NOMOR tiket (bukan id). Dipakai hyperlink "#NNNNNNNN"
        // di internal note - di-resolve ke id lalu redirect ke halaman tiket.
        Route::get('/ref/{number}', [TicketViewController::class, 'showByNumber'])->name('ref');
        Route::get('/{id}', [TicketViewController::class, 'show'])->name('show');
    });

    // Header quick search (Ctrl+K) - each group is limited inside the controller by the menus the person holds.
    // "History" tab data (who changed what) - record types and their menus are listed in the controller.
    Route::get('/history/{type}/{id}', \App\Http\Controllers\RecordHistoryController::class)->whereNumber('id')->name('record-history');

    Route::get('/global-search', \App\Http\Controllers\GlobalSearchController::class)->middleware('throttle:60,1')->name('global-search');

    // ==================== NOTIFICATIONS ====================
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');

    Route::get('/announcements/pending', [\App\Http\Controllers\AnnouncementController::class, 'pending'])->name('announcements.pending');
    Route::post('/announcements/dismiss', [\App\Http\Controllers\AnnouncementController::class, 'dismiss'])->name('announcements.dismiss');

    // ==================== MANAGEMENT ====================
    Route::prefix('management')->name('management.')->group(function () {
        Route::get('/roles', [RoleController::class, 'page'])
            ->middleware('menu:management.roles')
            ->name('roles.index');

        // Menu Access per role - halaman penuh (HC-D63/D64), menggantikan modal sempit di daftar Role.
        Route::get('/roles/{id}/menu-access', [\App\Http\Controllers\Management\RoleMenuAccessController::class, 'page'])
            ->whereNumber('id')
            ->middleware('menu:management.roles')
            ->name('roles.menu-access');

        Route::get('/permissions', [MenuController::class, 'page'])
            ->middleware('menu:management.permissions')
            ->name('permissions.index');

        // Halaman Menu Management (tab Menu Settings dan ESS Settings). Penulisan lewat MenuVisibilityService, dibatasi 20 per menit.
        $menuSettings = \App\Http\Controllers\Management\MenuSettingsController::class;
        Route::get('/menu-settings', [$menuSettings, 'index'])
            ->middleware('menu:management.menu-settings,management.ess-settings,management.permissions')
            ->name('menu-settings.index');
        Route::get('/menu-settings/data', [$menuSettings, 'data'])
            ->middleware('menu:management.menu-settings')
            ->name('menu-settings.data');
        // View membuka halaman; Edit = ubah status / terapkan massal / pulihkan; Create = tambah perlindungan; Delete = lepas perlindungan dan bersihkan slug yatim.
        Route::middleware(['menu:management.menu-settings', 'throttle:20,1'])->group(function () use ($menuSettings) {
            Route::post('/menu-settings/state', [$menuSettings, 'updateState'])->middleware('menu.can:management.menu-settings,edit')->name('menu-settings.state');
            Route::post('/menu-settings/restore', [$menuSettings, 'restore'])->middleware('menu.can:management.menu-settings,edit')->name('menu-settings.restore');
            Route::post('/menu-settings/protection', [$menuSettings, 'updateProtection'])->middleware('menu.can:management.menu-settings,create')->name('menu-settings.protection');
            Route::post('/menu-settings/protection/remove', [$menuSettings, 'removeProtection'])->middleware('menu.can:management.menu-settings,delete')->name('menu-settings.protection.remove');
            Route::post('/menu-settings/prune', [$menuSettings, 'pruneOrphans'])->middleware('menu.can:management.menu-settings,delete')->name('menu-settings.prune');
        });

        // Tab ESS Settings: rute dan namanya tetap; GET menampilkan tab ESS pada halaman gabungan.
        Route::get('/ess-settings', [\App\Http\Controllers\Management\EssSettingsController::class, 'index'])
            ->middleware('menu:management.ess-settings,management.permissions')
            ->name('ess-settings.index');
        Route::post('/ess-settings', [\App\Http\Controllers\Management\EssSettingsController::class, 'update'])
            ->middleware('menu:management.ess-settings,management.permissions')
            ->name('ess-settings.update');

        // D182 - pengelolaan grup dropdown ESS, slug SAMA dengan ESS Settings
        // di atas (halaman yang sama, bukan fitur terpisah).
        Route::post('/ess-settings/groups', [\App\Http\Controllers\Management\EssSettingsController::class, 'storeGroup'])
            ->middleware('menu:management.ess-settings,management.permissions')
            ->name('ess-settings.groups.store');
        Route::post('/ess-settings/groups/{group}/update', [\App\Http\Controllers\Management\EssSettingsController::class, 'updateGroup'])
            ->middleware('menu:management.ess-settings,management.permissions')
            ->name('ess-settings.groups.update');
        Route::post('/ess-settings/groups/{group}/delete', [\App\Http\Controllers\Management\EssSettingsController::class, 'destroyGroup'])
            ->middleware('menu:management.ess-settings,management.permissions')
            ->name('ess-settings.groups.destroy');

        Route::get('/holidays', [\App\Http\Controllers\HolidayManagementController::class, 'page'])
            ->middleware('menu:management.holidays')
            ->name('holidays.index');

        // Master cabang - dipakai banyak menu (Attendance, Reimbursement, Purchase
        // Request, Cash Advance, ...), karena itu hidup di Management.
        Route::prefix('branches')->name('branches.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Management\BranchController::class, 'index'])
                ->middleware('menu:management.branches')
                ->name('index');

            Route::middleware('menu:management.branches.manage')->group(function () {
                Route::get('/create', [\App\Http\Controllers\Management\BranchController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\Management\BranchController::class, 'store'])->name('store');
                Route::get('/{branch}/edit', [\App\Http\Controllers\Management\BranchController::class, 'edit'])->name('edit');
                Route::post('/{branch}/update', [\App\Http\Controllers\Management\BranchController::class, 'update'])->name('update');
                Route::post('/{branch}/delete', [\App\Http\Controllers\Management\BranchController::class, 'destroy'])->name('destroy');
            });
        });

        Route::get('/hidden-tickets', [\App\Http\Controllers\HiddenTicketController::class, 'page'])
            ->middleware('menu:management.hidden-tickets')
            ->name('hidden-tickets.index');

        Route::get('/module-groups', [\App\Http\Controllers\ModuleGroupController::class, 'page'])
            ->middleware('menu:management.module-groups')
            ->name('module-groups.index');

        Route::prefix('ticket')->name('ticket.')->group(function () {
            Route::get('/document-type', [\App\Http\Controllers\DeliverableDocumentTypeController::class, 'page'])
                ->middleware('menu:management.ticket.document-type')
                ->name('document-type.index');
        });

        // Flow: pengaturan alur approval. Customer Mandays = flow pertama.
        Route::prefix('flow')->name('flow.')->group(function () {
            Route::get('/customer-mandays', [\App\Http\Controllers\CustomerMandaysFlowController::class, 'page'])
                ->middleware('menu:management.flow.customer-mandays')
                ->name('customer-mandays.index');
            Route::post('/customer-mandays', [\App\Http\Controllers\CustomerMandaysFlowController::class, 'sync'])
                ->middleware('menu:management.flow.customer-mandays')
                ->name('customer-mandays.sync');
        });

        Route::prefix('delivery')->name('delivery.')->group(function () {
            Route::get('/project', [\App\Http\Controllers\DeliveryProjectTypeController::class, 'page'])
                ->middleware('menu:management.delivery.project')
                ->name('project.index');
            Route::get('/support', [\App\Http\Controllers\DeliverySupportTypeController::class, 'page'])
                ->middleware('menu:management.delivery.support')
                ->name('support.index');
        });

        // Management → Employee: settings of each section of the employee profile (dropdown lists + rules). The tab a route belongs to is a
        // literal of the route group's own prefix, never a request value; View opens the tab, Create adds an option, Edit changes / moves one or the rules, Delete removes one.
        Route::prefix('employee')->name('employee.')->group(function () {
            $pages = [
                'basic-data' => 'basicData', 'address' => 'address', 'identification' => 'identification', 'family' => 'family', 'education' => 'education',
                'qualification' => 'qualification', 'contract' => 'contract', 'bank' => 'bank', 'payment' => 'payment', 'attachment' => 'attachment',
            ];

            foreach ($pages as $section => $action) {
                $slug = \App\Support\Management\EmployeeMasterSettings::SLUGS[$section];
                $can = fn (string $ability) => "menu.can:{$slug},{$ability}";

                Route::prefix($section)->name("{$section}.")->middleware("menu:{$slug}")->group(function () use ($action, $can) {
                    Route::get('/', [\App\Http\Controllers\ManagementEmployeeController::class, $action])->name('index');

                    $settings = \App\Http\Controllers\Management\EmployeeSettingsController::class;
                    Route::post('/options', [$settings, 'storeOption'])->name('options.store')->middleware($can('create'));
                    Route::post('/settings', [$settings, 'updateSettings'])->name('settings.update')->middleware($can('edit'));
                    Route::whereNumber('optionId')->group(function () use ($settings, $can) {
                        Route::post('/options/{optionId}/update', [$settings, 'updateOption'])->name('options.update')->middleware($can('edit'));
                        Route::post('/options/{optionId}/move', [$settings, 'moveOption'])->name('options.move')->middleware($can('edit'));
                        Route::post('/options/{optionId}/delete', [$settings, 'destroyOption'])->name('options.destroy')->middleware($can('delete'));
                    });
                });
            }
        });
    });

    // ==================== ATTACHMENT PROXY ====================
    // Fetch file dari Microsoft Graph on-demand - tidak disimpan lokal
    Route::get('/attachments/{id}', [AttachmentController::class, 'show'])
        ->name('attachments.show')
        ->where('id', '[0-9]+');

    // ==================== LEAVE & PERMIT ATTENDANCE ROUTES ====================
    Route::get('/my-leave-permit', [\App\Http\Controllers\HR\LeavePermitController::class, 'myLeavePermitIndex'])->name('my-leave-permit');
});

// ==================== ATTACHMENT PROXY - TAUTAN TEAMS ====================
// Lampiran internal note yang ikut dikirim ke group chat tiket. Yang membukanya
// klien Teams milik orang tanpa sesi EcoSystem, jadi route ini SENGAJA di luar
// grup ber-CheckAuthToken - yang menjaganya middleware `signed`, bukan login.
//
// Tanda tangan = kapabilitas: siapa pun yang memegang tautannya bisa membuka
// berkasnya. Konsekuensi yang diterima sadar (23 Sep 2026) supaya gambar tetap
// tampil di riwayat chat. Aksesnya dicatat di AttachmentController.
// Tanda tangan divalidasi di AttachmentController::showForTeams, bukan lewat
// middleware `signed`: di belakang proxy produksi request terbaca http://
// walau tautannya https://, sehingga `signed` menolak semua tautan (gambar
// rusak di Teams, 11 Nov 2026). Lihat TeamsOutboxService::teamsAttachmentUrl.
Route::get('/teams/attachments/{id}', [AttachmentController::class, 'showForTeams'])
    ->name('attachments.teams')
    ->where('id', '[0-9]+');

// ==================== ROOT REDIRECT ====================

Route::get('/', function () {
    if (session()->has('auth_token')) {
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

// ==================== DELIVERY SUPPORT ROUTES ====================
// Include delivery support module routes
require __DIR__ . '/delivery-support.php';

// ==================== HR & GENERAL ROUTES ====================
// Include HR & General module routes (KPI, Attendance, Branches, Shifts, Reimbursement, Purchase Request)
require __DIR__ . '/hr-general.php';

// ==================== COMMERCIAL & FINANCE ROUTES ====================
// Payroll, BPJS, PPh 21 (berkas baru; modul aditif)
require __DIR__ . '/finance.php';

// ==================== EXTERNAL (KONSULTAN EKSTERNAL) ROUTES ====================
// Consultants, Timesheet & Payment (placeholder), External Contract, dan tiga surat konsultan (berkas baru; modul aditif)
require __DIR__ . '/hr-external.php';

// ==================== OFFBOARDING + REGISTER DASAR HUKUM ROUTES ====================
// Offboarding (HR & General) dan Legal Basis (Finance) - berkas baru; modul aditif
require __DIR__ . '/hr-offboarding.php';

// ==================== COMPLIANCE ROUTES ====================
// My Compliance (semua pengguna login) dan manajemen Compliance di Legal (berkas baru; modul aditif)
require __DIR__ . '/compliance.php';

// ==================== WEB REPORT ROUTES ====================
// Formulir laporan PUBLIK tanpa login (tombolnya di halaman login) dan Web Report Management di Control Center (berkas baru; modul aditif)
require __DIR__ . '/web-report.php';

// ==================== SALES COMPLIANCE APPROVAL + VENDOR ONBOARDING ROUTES ====================
// Business & Legal: persetujuan compliance deal sales dan peninjauan pendaftaran vendor (berkas baru; modul aditif)
require __DIR__ . '/legal-compliance.php';
require __DIR__ . '/vendor-portal.php';

require __DIR__ . '/sales-portal.php';

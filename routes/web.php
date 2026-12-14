<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\Auth\SessionHeartbeatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Staff\AccountController;
use App\Http\Controllers\Staff\ActivityLogController;
use App\Http\Controllers\Staff\AnalyticsController;
use App\Http\Controllers\Staff\AssessmentScheduleController;
use App\Http\Controllers\Staff\FlagSettingController;
use App\Http\Controllers\Staff\FlaggedResponseController;
use App\Http\Controllers\Staff\InstitutionController;
use App\Http\Controllers\Staff\InstitutionalReportController;
use App\Http\Controllers\Staff\InterpretationRangeController;
use App\Http\Controllers\Staff\InventorySubmissionController;
use App\Http\Controllers\Staff\QuestionBankController;
use App\Http\Controllers\Staff\StudentController;
use App\Http\Controllers\Staff\YearLevelController;
use App\Http\Middleware\EnsureUserIsSystemAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::get('/portal/dashboard', function () {
    return redirect()->route('dashboard');
})->middleware(['auth', 'verified']);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->middleware('throttle:6,1')
        ->name('profile.destroy');

    // Announcements Feed & Show
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
    Route::get('/announcements/{announcement}/attachment', [AnnouncementController::class, 'attachment'])->name('announcements.attachment');

    // 3rd Year Inventory
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory', [InventoryController::class, 'store'])->name('inventory.store');
    Route::post('/inventory/validate-section', [InventoryController::class, 'validateSection'])->name('inventory.validate-section');

    // Inventory History
    Route::get('/inventory/history', [InventoryController::class, 'history'])->name('inventory.history');
    Route::get('/inventory/history/{id}', [InventoryController::class, 'showHistory'])->name('inventory.history.show');

    // Student Section Confirmation
    Route::get('/confirm-section', [\App\Http\Controllers\Student\SectionConfirmationController::class, 'show'])->name('student.section-confirmation.show');
    Route::post('/confirm-section/review', [\App\Http\Controllers\Student\SectionConfirmationController::class, 'review'])->name('student.section-confirmation.review');
    Route::post('/confirm-section', [\App\Http\Controllers\Student\SectionConfirmationController::class, 'store'])->name('student.section-confirmation.store');
});

    Route::post('/session/heartbeat', [SessionHeartbeatController::class, 'store'])
        ->middleware(['auth', 'throttle:30,1'])
        ->name('session.heartbeat');

    Route::get('/avatars/{user}', [ProfileController::class, 'avatar'])
        ->middleware(['auth'])
        ->name('avatars.show');

    Route::post('/confirm-action-password', [\App\Http\Controllers\Auth\ActionPasswordConfirmationController::class, 'store'])
        ->middleware(['auth', 'verified', 'counselor_or_admin'])
        ->name('action-password-confirm.store');

Route::middleware(['auth', 'verified', 'counselor_or_admin'])->group(function () {
    // Announcements Counselor/Admin CRUD
    Route::get('/manage/announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('/manage/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('/manage/announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
    Route::put('/manage/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::patch('/manage/announcements/{announcement}/unpublish', [AnnouncementController::class, 'unpublish'])->name('announcements.unpublish');
        Route::delete('/manage/announcements/{announcement}', [AnnouncementController::class, 'destroy'])
            ->middleware('confirm_action_password:announcements.destroy')
            ->name('announcements.destroy');

        // Question Bank
        Route::get('/manage/question-bank', [QuestionBankController::class, 'index'])->name('question-bank.index');
        Route::get('/manage/question-bank/create', [QuestionBankController::class, 'create'])->name('question-bank.create');
        Route::post('/manage/question-bank', [QuestionBankController::class, 'store'])->name('question-bank.store');
        Route::get('/manage/question-bank/{category}/edit', [QuestionBankController::class, 'edit'])->name('question-bank.edit');
        Route::put('/manage/question-bank/{category}', [QuestionBankController::class, 'update'])->name('question-bank.update');
        Route::delete('/manage/question-bank/{category}', [QuestionBankController::class, 'destroy'])
            ->middleware('confirm_action_password:question_bank.destroy')
            ->name('question-bank.destroy');
        Route::post('/manage/question-bank/assign-year-level', [QuestionBankController::class, 'assignYearLevel'])->name('question-bank.assign-year-level');
        Route::delete('/manage/question-bank/assignments/{assignment}', [QuestionBankController::class, 'removeYearLevel'])->name('question-bank.remove-year-level');
        Route::post('/manage/question-bank/sync-assignments/{category}', [QuestionBankController::class, 'syncYearLevels'])->name('question-bank.sync-assignments');
        Route::post('/manage/question-bank/{category}/items', [QuestionBankController::class, 'storeItem'])->name('question-bank.items.store');
        Route::put('/manage/question-bank/{category}/items/{item}', [QuestionBankController::class, 'updateItem'])->name('question-bank.items.update');
        Route::delete('/manage/question-bank/{category}/items/{item}', [QuestionBankController::class, 'destroyItem'])
            ->middleware('confirm_action_password:question_bank.item.destroy')
            ->name('question-bank.items.destroy');

    // Schedules
    Route::get('/manage/schedules', [AssessmentScheduleController::class, 'index'])->name('schedules.index');
    Route::get('/manage/schedules/create', [AssessmentScheduleController::class, 'create'])->name('schedules.create');
    Route::post('/manage/schedules', [AssessmentScheduleController::class, 'store'])->name('schedules.store');
    Route::get('/manage/schedules/{schedule}/edit', [AssessmentScheduleController::class, 'edit'])->name('schedules.edit');
    Route::put('/manage/schedules/{schedule}', [AssessmentScheduleController::class, 'update'])->name('schedules.update');

    // Submissions review
    Route::get('/manage/inventory', [InventorySubmissionController::class, 'index'])->name('staff.inventory.index');
    Route::get('/manage/inventory/{submission}', [InventorySubmissionController::class, 'show'])->name('staff.inventory.show');
    Route::post('/manage/inventory/{submission}/reassess', [InventorySubmissionController::class, 'reassess'])->name('staff.inventory.reassess');
    Route::get('/manage/inventory/{submission}/export', [InventorySubmissionController::class, 'exportPdf'])
        ->middleware('confirm_action_password:inventory.export_pdf')
        ->name('staff.inventory.export');
    Route::patch('/manage/inventory/flags/{flag}/review', [InventorySubmissionController::class, 'reviewFlag'])->name('staff.inventory.flags.review');

    // Flagged Responses Dedicated Page
    Route::get('/flagged-responses', [FlaggedResponseController::class, 'index'])->name('staff.flags.index');
    Route::patch('/flagged-responses/{flag}/review', [FlaggedResponseController::class, 'toggleReview'])->name('staff.flags.review');
    Route::patch('/flagged-responses/submissions/{submission}/review', [FlaggedResponseController::class, 'reviewSubmission'])->name('staff.flags.review-submission');

    // Student Directory
    Route::get('/manage/students', [StudentController::class, 'index'])->name('staff.students.index');
    Route::get('/manage/students/{student}', [StudentController::class, 'show'])->name('staff.students.show');

    // Analytics Dashboard & Institutional Reports
    Route::get('/manage/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/manage/analytics/export', [AnalyticsController::class, 'export'])
        ->middleware('confirm_action_password:analytics.export_csv')
        ->name('analytics.export');
    Route::get('/manage/reports/{reportType}/pdf', [InstitutionalReportController::class, 'exportPdf'])
        ->middleware('confirm_action_password:reports.export_pdf')
        ->name('reports.export.pdf');
    Route::get('/manage/reports/{reportType}/csv', [InstitutionalReportController::class, 'exportCsv'])
        ->middleware('confirm_action_password:reports.export_csv')
        ->name('reports.export.csv');

    // Counselor Self-Scoped Activity Timeline ("My activity")
    Route::get('/manage/my-activity', [ActivityLogController::class, 'myActivity'])->name('my-activity.index');
    Route::get('/manage/my-activity/{activityLog}', [ActivityLogController::class, 'showMyActivity'])->name('my-activity.show');

    // Read-Only Historical Academic Year Records (System Admin & Authorized Guidance Staff)
    Route::get('/manage/institution/academic-years/{academic_year}/records', [\App\Http\Controllers\Staff\HistoricalRecordsController::class, 'index'])
        ->name('institution.academic-years.records');
    Route::get('/manage/institution/academic-years/{academic_year}/records/{submission}', [\App\Http\Controllers\Staff\HistoricalRecordsController::class, 'show'])
        ->name('institution.academic-years.records.show');

    // Year Level Management
    Route::get('/manage/year-levels', [YearLevelController::class, 'index'])->name('year-levels.index');
    Route::post('/manage/year-levels/bulk-promote', [YearLevelController::class, 'bulkPromote'])
        ->middleware([EnsureUserIsSystemAdmin::class, 'confirm_action_password:year_levels.bulk_promote'])
        ->name('year-levels.bulk-promote');
    Route::post('/manage/year-levels/{user}/override', [YearLevelController::class, 'override'])
        ->middleware(EnsureUserIsSystemAdmin::class)
        ->name('year-levels.override');
    Route::get('/manage/year-levels/audit', [YearLevelController::class, 'audit'])->name('year-levels.audit');

    // Institution Settings & Admin Tools (System Admin Only)
    Route::middleware(EnsureUserIsSystemAdmin::class)->group(function () {
        // Flag Settings
        Route::get('/manage/flag-settings', [FlagSettingController::class, 'index'])->name('flag-settings.index');
        Route::put('/manage/flag-settings', [FlagSettingController::class, 'update'])
            ->middleware('confirm_action_password:flag_settings.update')
            ->name('flag-settings.update');
        Route::post('/manage/flag-settings/reset', [FlagSettingController::class, 'resetDefaults'])
            ->middleware('confirm_action_password:flag_settings.reset')
            ->name('flag-settings.reset');

        Route::get('/manage/institution', [InstitutionController::class, 'index'])->name('institution.index');
        Route::post('/manage/institution/departments', [InstitutionController::class, 'storeDepartment'])->name('institution.departments.store');
        Route::put('/manage/institution/departments/{department}', [InstitutionController::class, 'updateDepartment'])->name('institution.departments.update');
        Route::delete('/manage/institution/departments/{department}', [InstitutionController::class, 'destroyDepartment'])
            ->middleware('confirm_action_password:institution.department.destroy')
            ->name('institution.departments.destroy');
        Route::patch('/manage/institution/departments/{department}/restore', [InstitutionController::class, 'restoreDepartment'])->name('institution.departments.restore');

        Route::post('/manage/institution/programs', [InstitutionController::class, 'storeProgram'])->name('institution.programs.store');
        Route::put('/manage/institution/programs/{program}', [InstitutionController::class, 'updateProgram'])->name('institution.programs.update');
        Route::delete('/manage/institution/programs/{program}', [InstitutionController::class, 'destroyProgram'])
            ->middleware('confirm_action_password:institution.program.destroy')
            ->name('institution.programs.destroy');
        Route::patch('/manage/institution/programs/{program}/restore', [InstitutionController::class, 'restoreProgram'])->name('institution.programs.restore');

        // Academic Years (System Admin Only)
        Route::post('/manage/institution/academic-years', [InstitutionController::class, 'storeAcademicYear'])->name('institution.academic-years.store');
        Route::put('/manage/institution/academic-years/{academic_year}', [InstitutionController::class, 'updateAcademicYear'])->name('institution.academic-years.update');
        Route::delete('/manage/institution/academic-years/{academic_year}', [InstitutionController::class, 'destroyAcademicYear'])
            ->middleware('confirm_action_password:institution.academic_year.destroy')
            ->name('institution.academic-years.destroy');
        Route::patch('/manage/institution/academic-years/{academic_year}/restore', [InstitutionController::class, 'restoreAcademicYear'])->name('institution.academic-years.restore');
        Route::patch('/manage/institution/academic-years/{academic_year}/set-current', [InstitutionController::class, 'setCurrentAcademicYear'])
            ->middleware('confirm_action_password:institution.academic_year.activate')
            ->name('institution.academic-years.set-current');

        // Interpretation Ranges (System Admin Only due to clinical validation concerns)
        Route::post('/manage/question-bank/{question_category}/ranges', [InterpretationRangeController::class, 'store'])->name('interpretation-ranges.store');
        Route::put('/manage/question-bank/{question_category}/ranges/{range}', [InterpretationRangeController::class, 'update'])->name('interpretation-ranges.update');
        Route::delete('/manage/question-bank/{question_category}/ranges/{range}', [InterpretationRangeController::class, 'destroy'])
            ->middleware('confirm_action_password:interpretation_ranges.destroy')
            ->name('interpretation-ranges.destroy');

        // Account Management (System Admin Only)
        Route::get('/manage/accounts', [AccountController::class, 'index'])->name('manage.accounts.index');
        Route::post('/manage/accounts', [AccountController::class, 'store'])->name('manage.accounts.store');
        Route::put('/manage/accounts/{user}', [AccountController::class, 'update'])
            ->middleware('confirm_action_password:accounts.update')
            ->name('manage.accounts.update');
        Route::patch('/manage/accounts/{user}/toggle-status', [AccountController::class, 'toggleStatus'])
            ->middleware('confirm_action_password:accounts.toggle_status')
            ->name('manage.accounts.toggle-status');
        Route::post('/manage/accounts/{user}/password-reset', [AccountController::class, 'triggerPasswordReset'])
            ->middleware('confirm_action_password:accounts.password_reset')
            ->name('manage.accounts.password-reset');

        // Student Status and Archiving (System Admin Only)
        Route::patch('/manage/students/{student}/archive', [StudentController::class, 'archive'])
            ->middleware('confirm_action_password:students.archive')
            ->name('staff.students.archive');
        Route::patch('/manage/students/{student}/unarchive', [StudentController::class, 'unarchive'])->name('staff.students.unarchive');

        // Centralized Activity Logs (System Admin Only, Append-Only)
        Route::get('/manage/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('/manage/activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->name('activity-logs.show');
    });
});

require __DIR__.'/auth.php';

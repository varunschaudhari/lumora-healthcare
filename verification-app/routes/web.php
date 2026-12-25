<?php

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\InsuranceCompanyController;
use App\Http\Controllers\Admin\PracticeController;
use App\Http\Controllers\Admin\ReportSettingsController;
use App\Http\Controllers\Admin\SecurityPolicyController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\KeepAliveController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientMatchController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\VerificationAssignmentController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\VerificationDocumentController;
use App\Http\Controllers\VerificationPdfController;
use App\Http\Controllers\WorklistController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
| Sign-in, password reset and the two-factor challenge are Fortify's routes.
| Every app page below needs: signed in (auth), MFA set up (mfa). The web
| group also signs out deactivated accounts and sessions over 12 hours old.
*/

Route::redirect('/', '/dashboard')->name('home');

// Invitation links: choose a password for the first time.
Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation', [InvitationController::class, 'store'])->name('invitation.store');
});

Route::middleware('auth')->group(function () {
    Route::get('two-factor/setup', TwoFactorSetupController::class)->name('two-factor.setup');
    Route::post('session/keep-alive', KeepAliveController::class)->name('session.keep-alive');

    Route::middleware('mfa')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // The worklist: what to do next. Claiming, handing back and assigning work.
        Route::get('worklist', WorklistController::class)->name('worklist');
        Route::post('verifications/{verification}/claim', [VerificationAssignmentController::class, 'claim'])->name('verifications.claim');
        Route::post('verifications/{verification}/release', [VerificationAssignmentController::class, 'release'])->name('verifications.release');
        Route::put('verifications/{verification}/assignee', [VerificationAssignmentController::class, 'assign'])->name('verifications.assign');

        // Appointment schedules: each appointment becomes a Pending verification on the worklist.
        // Staff import for their own practices (others are "not found"), admins for any.
        Route::prefix('schedules')->name('schedules.')->controller(ScheduleController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::get('{import}', 'show')->name('show');
            Route::put('{import}/sheet', 'sheet')->name('sheet');
            Route::put('{import}/mapping', 'mapping')->name('mapping');
            Route::put('{import}/payers', 'payers')->name('payers');
            Route::put('{import}/duplicates', 'duplicates')->name('duplicates');
            Route::post('{import}/start', 'start')->middleware('throttle:10,1')->name('start');
            Route::post('{import}/resume', 'resume')->middleware('throttle:10,1')->name('resume');
            Route::post('{import}/cancel', 'cancel')->name('cancel');
            Route::get('{import}/errors', 'errorReport')->name('errors');
        });

        // Verifications. Records from practices the user can't see are "not found" (404).
        Route::post('verifications/patient-matches', PatientMatchController::class)
            ->middleware('throttle:60,1')
            ->name('verifications.patient-matches');
        Route::resource('verifications', VerificationController::class)->except(['destroy']);
        Route::post('verifications/{verification}/documents', [VerificationDocumentController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('verifications.documents.store');
        Route::get('verifications/{verification}/documents/{document}', [VerificationDocumentController::class, 'show'])
            ->name('verifications.documents.show');
        Route::delete('verifications/{verification}/documents/{document}', [VerificationDocumentController::class, 'destroy'])
            ->name('verifications.documents.destroy');
        // Making a PDF takes a second or two of server time, so it is rate limited.
        Route::get('verifications/{verification}/pdf', [VerificationPdfController::class, 'latest'])
            ->middleware('throttle:20,1')
            ->name('verifications.pdf.latest');
        Route::get('verifications/{verification}/pdf/{pdfVersion}', [VerificationPdfController::class, 'show'])
            ->name('verifications.pdf.show');
        Route::get('search', SearchController::class)
            ->middleware('throttle:60,1')
            ->name('search');
        Route::get('patients/{patient}', [PatientController::class, 'show'])
            ->name('patients.show');

        // Reports: employees see their own productivity; the rest are for admins.
        Route::redirect('reports', '/reports/productivity')->name('reports.index');
        Route::get('reports/productivity', [ReportController::class, 'productivity'])->name('reports.productivity');
        Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
        Route::get('reports/insurance-companies', [ReportController::class, 'insuranceCompanies'])->name('reports.insurance-companies');
        Route::get('reports/failure-reasons', [ReportController::class, 'failureReasons'])->name('reports.failure-reasons');
        Route::get('reports/{report}/download', [ReportController::class, 'download'])
            ->whereIn('report', ['productivity', 'monthly', 'insurance-companies'])
            ->middleware('throttle:20,1')
            ->name('reports.download');

        // Your own account.
        Route::prefix('account')->name('account.')->group(function () {
            Route::redirect('/', '/account/profile')->name('index');
            Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::get('security', [SecurityController::class, 'edit'])->middleware(RequirePassword::class)->name('security.edit');
            Route::put('password', [SecurityController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
        });

        // Admins only.
        Route::middleware('can:admin')->group(function () {
            Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
            Route::get('employees/{user}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
            Route::put('employees/{user}', [EmployeeController::class, 'update'])->name('employees.update');
            Route::post('employees/{user}/deactivate', [EmployeeController::class, 'deactivate'])->name('employees.deactivate');
            Route::post('employees/{user}/reactivate', [EmployeeController::class, 'reactivate'])->name('employees.reactivate');
            Route::post('employees/{user}/reset-mfa', [EmployeeController::class, 'resetMfa'])->name('employees.reset-mfa');
            Route::post('employees/{user}/resend-invitation', [EmployeeController::class, 'resendInvitation'])->name('employees.resend-invitation');

            Route::prefix('settings')->name('settings.')->group(function () {
                Route::redirect('/', '/settings/practices')->name('index');

                Route::resource('practices', PracticeController::class)
                    ->except(['show', 'destroy'])
                    ->parameters(['practices' => 'client']);
                Route::post('practices/{client}/deactivate', [PracticeController::class, 'deactivate'])->name('practices.deactivate');
                Route::post('practices/{client}/reactivate', [PracticeController::class, 'reactivate'])->name('practices.reactivate');

                Route::resource('insurance-companies', InsuranceCompanyController::class)
                    ->except(['show', 'destroy'])
                    ->parameters(['insurance-companies' => 'insuranceCompany']);
                Route::post('insurance-companies/{insuranceCompany}/deactivate', [InsuranceCompanyController::class, 'deactivate'])->name('insurance-companies.deactivate');
                Route::post('insurance-companies/{insuranceCompany}/reactivate', [InsuranceCompanyController::class, 'reactivate'])->name('insurance-companies.reactivate');

                // Spreadsheet imports (the Google Sheets migration).
                Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
                Route::get('imports/create', [ImportController::class, 'create'])->name('imports.create');
                Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:10,1')->name('imports.store');
                Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
                Route::put('imports/{import}/sheet', [ImportController::class, 'sheet'])->name('imports.sheet');
                Route::put('imports/{import}/mapping', [ImportController::class, 'mapping'])->name('imports.mapping');
                Route::put('imports/{import}/payers', [ImportController::class, 'payers'])->name('imports.payers');
                Route::put('imports/{import}/duplicates', [ImportController::class, 'duplicates'])->name('imports.duplicates');
                Route::post('imports/{import}/start', [ImportController::class, 'start'])->middleware('throttle:10,1')->name('imports.start');
                Route::post('imports/{import}/resume', [ImportController::class, 'resume'])->middleware('throttle:10,1')->name('imports.resume');
                Route::post('imports/{import}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');
                Route::get('imports/{import}/errors', [ImportController::class, 'errorReport'])->name('imports.errors');

                Route::get('reports', [ReportSettingsController::class, 'edit'])->name('reports.edit');
                Route::put('reports', [ReportSettingsController::class, 'update'])->name('reports.update');
                Route::get('security', SecurityPolicyController::class)->name('security');
                Route::get('audit-log', AuditLogController::class)->name('audit-log');
            });
        });
    });
});

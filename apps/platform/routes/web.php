<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\EmployeeAccessController;
use App\Http\Controllers\EmployeeProfileController;
use App\Http\Controllers\EmployeeReportController;
use App\Http\Controllers\ManagerOverviewController;
use App\Http\Controllers\ManagerReportController;
use App\Http\Controllers\PeriodSummaryController;
use App\Http\Controllers\PlatformController;
use App\Http\Controllers\ServiceFactsController;
use App\Http\Controllers\TrackingDemoController;
use App\Http\Controllers\UiLocaleController;
use App\Http\Controllers\VideoTrackingController;
use App\Http\Controllers\WorkforceController;
use App\Http\Controllers\WorkInsightsController;
use App\Http\Middleware\PlatformAdministrator;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');
Route::get('demo/tracking', [TrackingDemoController::class, 'show']);
Route::get('demo/tracking/video', [TrackingDemoController::class, 'video']);
Route::post('locale', [UiLocaleController::class, 'update'])->middleware('throttle:20,1');

Route::middleware(['auth', 'verified', PlatformAdministrator::class, 'password.confirm:password.confirm,600'])->prefix('platform')->group(function () {
    Route::get('/', [PlatformController::class, 'index']);
    Route::post('companies/{tenant}/status', [PlatformController::class, 'status'])->whereNumber('tenant')->middleware('throttle:10,1');
    Route::post('video-tracking', [VideoTrackingController::class, 'platform'])->middleware('throttle:10,1');
    Route::post('companies/{tenant}/diagnostics', [PlatformController::class, 'start'])->whereNumber('tenant')->middleware('throttle:10,1');
    Route::get('diagnostics/{access}', [PlatformController::class, 'show'])->whereNumber('access')->middleware('throttle:30,1');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('tenants/{tenant}/attendance', [AttendanceController::class, 'index'])->whereNumber('tenant');
    Route::post('tenants/{tenant}/attendance/schedule', [AttendanceController::class, 'schedule'])->whereNumber('tenant')->middleware('throttle:10,1');
    Route::post('tenants/{tenant}/attendance/{session}/correct', [AttendanceController::class, 'correct'])->whereNumber(['tenant', 'session'])->middleware('throttle:10,1');
    Route::get('tenants/{tenant}/employees/{membership}/summaries', [PeriodSummaryController::class, 'index'])->whereNumber(['tenant', 'membership']);
    Route::post('tenants/{tenant}/employees/{membership}/summaries', [PeriodSummaryController::class, 'store'])->whereNumber(['tenant', 'membership'])->middleware('throttle:5,1');
    Route::get('tenants/{tenant}/summaries/{summary}', [PeriodSummaryController::class, 'show'])->whereNumber(['tenant', 'summary'])->middleware('throttle:30,1');
    Route::post('tenants/{tenant}/summaries/{summary}/resume', [PeriodSummaryController::class, 'resume'])->whereNumber(['tenant', 'summary'])->middleware('throttle:5,1');
    Route::post('tenants/{tenant}/summaries/{summary}/retry', [PeriodSummaryController::class, 'retry'])->whereNumber(['tenant', 'summary'])->middleware('throttle:5,1');
    Route::post('tenants/{tenant}/video-tracking', [VideoTrackingController::class, 'company'])->whereNumber('tenant')->middleware('throttle:10,1');
    Route::post('tenants/{tenant}/reports/{report}/tracking', [VideoTrackingController::class, 'store'])->whereNumber(['tenant', 'report'])->middleware('throttle:10,1');
    Route::get('tenants/{tenant}/reports/{report}/tracking', [VideoTrackingController::class, 'index'])->whereNumber(['tenant', 'report'])->middleware('throttle:60,1');
    Route::get('tenants/{tenant}/employees/{membership}/reports', [ManagerOverviewController::class, 'index'])->whereNumber(['tenant', 'membership']);
    Route::post('tenants/{tenant}/reports/{report}/service-facts', [ServiceFactsController::class, 'store'])->whereNumber(['tenant', 'report'])->middleware('throttle:30,1');
    Route::get('tenants/{tenant}/insights', [WorkInsightsController::class, 'index'])->whereNumber('tenant');
    Route::get('tenants/{tenant}/reports/by-day', [ManagerReportController::class, 'day'])->whereNumber('tenant');
    Route::post('tenants/{tenant}/employees/{membership}/profile', [EmployeeProfileController::class, 'managerUpdate'])->whereNumber(['tenant', 'membership'])->middleware('throttle:20,1');
    Route::get('tenants/{tenant}/employees/{membership}/photo', [EmployeeProfileController::class, 'managerPhoto'])->whereNumber(['tenant', 'membership']);
    Route::get('tenants/{tenant}/reports', [ManagerReportController::class, 'index'])->whereNumber('tenant');
    Route::get('tenants/{tenant}/reports/export', [ManagerReportController::class, 'export'])->whereNumber('tenant')->middleware('throttle:2,1');
    Route::get('tenants/{tenant}/reports/{report}/source-history/{change}', [ManagerReportController::class, 'sourceHistory'])->whereNumber(['tenant', 'report', 'change']);
    Route::get('tenants/{tenant}/reports/{report}', [ManagerReportController::class, 'show'])->whereNumber(['tenant', 'report']);
    Route::delete('tenants/{tenant}/reports/{report}', [ManagerReportController::class, 'destroy'])->whereNumber(['tenant', 'report'])->middleware('throttle:10,1');
    Route::get('tenants/{tenant}/reports/{report}/media/{media}', [ManagerReportController::class, 'media'])->whereNumber(['tenant', 'report', 'media']);
    Route::get('tenants/{tenant}/reports/{report}/media/{media}/assets/{asset}', [ManagerReportController::class, 'videoAsset'])->whereNumber(['tenant', 'report', 'media', 'asset']);
    Route::post('tenants/{tenant}/reports/{report}/review', [ManagerReportController::class, 'review'])->whereNumber(['tenant', 'report'])->middleware('throttle:30,1');
    Route::post('tenants/{tenant}/reports/{report}/retry', [ManagerReportController::class, 'retry'])->whereNumber(['tenant', 'report'])->middleware('throttle:10,1');
    Route::post('tenants/{tenant}/work', [ManagerReportController::class, 'work'])->whereNumber('tenant')->middleware('throttle:30,1');
    Route::post('tenants/{tenant}/work/{work}/close', [ManagerReportController::class, 'closeWork'])->whereNumber(['tenant', 'work']);
    Route::get('dashboard', [WorkforceController::class, 'index'])->name('dashboard');
    Route::get('tenants/{tenant}/team', [WorkforceController::class, 'index'])->whereNumber('tenant')->name('team');
    Route::post('tenants', [WorkforceController::class, 'createTenant'])->middleware('throttle:10,1');
    Route::post('tenants/{tenant}/employees', [WorkforceController::class, 'addEmployee'])->whereNumber('tenant')->middleware('throttle:20,1');
    Route::post('tenants/{tenant}/employees/{membership}/invite', [WorkforceController::class, 'invite'])->whereNumber(['tenant', 'membership'])->middleware('throttle:20,1');
    Route::post('tenants/{tenant}/employees/{membership}/transfer', [WorkforceController::class, 'transfer'])->whereNumber(['tenant', 'membership'])->middleware('throttle:20,1');
    Route::post('tenants/{tenant}/employees/{membership}/revoke', [WorkforceController::class, 'revoke'])->whereNumber(['tenant', 'membership'])->middleware('throttle:20,1');
    Route::post('tenants/{tenant}/employees/{membership}/enable', [WorkforceController::class, 'enable'])->whereNumber(['tenant', 'membership'])->middleware('throttle:20,1');
    Route::post('tenants/{tenant}/employees/{membership}/visibility', [WorkforceController::class, 'visibility'])->whereNumber(['tenant', 'membership'])->middleware('throttle:20,1');
    Route::post('tenants/{tenant}/managers', [WorkforceController::class, 'addManager'])->whereNumber('tenant')->middleware('throttle:5,1');
    Route::post('tenants/{tenant}/managers/{membership}/disable', [WorkforceController::class, 'removeManager'])->whereNumber(['tenant', 'membership'])->middleware('throttle:5,1');
});

Route::inertia('employee/connect', 'employee/connect')->name('employee.connect');
Route::get('employee/device-clock', fn () => response()->json(['timestamp' => now()->timestamp]))->middleware('throttle:120,1');
Route::get('employee/activate', [EmployeeAccessController::class, 'activationPage'])->middleware('throttle:30,1');
Route::post('employee/activate', [EmployeeAccessController::class, 'activate'])->middleware('throttle:10,1');
Route::get('employee', [EmployeeAccessController::class, 'home'])->middleware('auth')->name('employee.home');
Route::post('employee/locale', [UiLocaleController::class, 'employee'])->middleware(['auth', 'throttle:20,1']);
Route::post('employee/attendance', [AttendanceController::class, 'clock'])->middleware(['auth', 'throttle:10,1']);
Route::post('employee/disconnect', [EmployeeAccessController::class, 'disconnect'])->middleware('auth');
Route::post('employee/profile', [EmployeeProfileController::class, 'update'])->middleware(['auth', 'throttle:10,1']);
Route::get('employee/profile/photo', [EmployeeProfileController::class, 'photo'])->middleware('auth');
Route::post('employee/reports', [EmployeeReportController::class, 'store'])->middleware(['auth', 'throttle:10,1']);
Route::get('employee/upload-receipt', [EmployeeReportController::class, 'receipt'])->middleware(['auth', 'throttle:30,1']);
Route::get('employee/report-days', [EmployeeReportController::class, 'day'])->middleware('auth');
Route::get('employee/history', [EmployeeReportController::class, 'history'])->middleware('auth');
Route::get('employee/upload', [EmployeeReportController::class, 'upload'])->middleware('auth');
Route::get('employee/report-progress', [EmployeeReportController::class, 'progress'])->middleware(['auth', 'throttle:60,1']);
Route::post('employee/reports/{report}/amend', [EmployeeReportController::class, 'change'])->whereNumber('report')->middleware(['auth', 'throttle:20,1']);
Route::delete('employee/reports/{report}', [EmployeeReportController::class, 'destroy'])->whereNumber('report')->middleware(['auth', 'throttle:20,1']);
Route::get('employee/reports/{report}', [EmployeeReportController::class, 'show'])->whereNumber('report')->middleware('auth');
Route::get('employee/reports/{report}/media/{media}', [EmployeeReportController::class, 'media'])->whereNumber(['report', 'media'])->middleware('auth');
Route::get('employee/reports/{report}/media/{media}/assets/{asset}', [EmployeeReportController::class, 'videoAsset'])->whereNumber(['report', 'media', 'asset'])->middleware('auth');

require __DIR__.'/settings.php';

<?php

use App\Http\Controllers\AdminMiscController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DoctorAttendanceController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\DoctorLeaveController;
use App\Http\Controllers\DoctorScheduleController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\MyScheduleController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientDocumentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PlaceholderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Support\Menu;
use Illuminate\Support\Facades\Route;

// Public hospital home page
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::middleware('auth')->group(function () {
    // Patient portal (full portal arrives in Phase 6)
    Route::get('/portal', [AdminMiscController::class, 'portal'])
        ->middleware('permission:portal.view')->name('portal');

    // Staff dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Global search
    Route::get('/search', GlobalSearchController::class)->name('search');

    // Profile (Breeze)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Departments (real CRUD — Phase 1 foundation)
    Route::middleware('permission:departments.view')->group(function () {
        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])
            ->middleware('permission:departments.create')->name('departments.store');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])
            ->middleware('permission:departments.update')->name('departments.update');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])
            ->middleware('permission:departments.delete')->name('departments.destroy');
    });

    // Patients (Phase 2A) — permission middleware + PatientPolicy in controllers
    Route::middleware('permission:patients.view')->group(function () {
        Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
        Route::get('/patients/search', [PatientController::class, 'search'])->name('patients.search');
        Route::get('/patients/create', [PatientController::class, 'create'])
            ->middleware('permission:patients.create')->name('patients.create');
        Route::post('/patients', [PatientController::class, 'store'])
            ->middleware('permission:patients.create')->name('patients.store');
        Route::get('/patients/{patient}', [PatientController::class, 'show'])->name('patients.show');
        Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])
            ->middleware('permission:patients.update')->name('patients.edit');
        Route::put('/patients/{patient}', [PatientController::class, 'update'])
            ->middleware('permission:patients.update')->name('patients.update');
        Route::delete('/patients/{patient}', [PatientController::class, 'destroy'])
            ->middleware('permission:patients.delete')->name('patients.destroy');
        Route::get('/patients/{patient}/card', [PatientController::class, 'card'])->name('patients.card');
        Route::get('/patients/{patient}/card/pdf', [PatientController::class, 'cardPdf'])->name('patients.card.pdf');
        // Private documents — authorized download route only, never public URLs
        Route::post('/patients/{patient}/documents', [PatientDocumentController::class, 'store'])
            ->middleware('permission:patients.update')->name('patients.documents.store');
        Route::get('/patients/{patient}/documents/{document}/download', [PatientDocumentController::class, 'download'])
            ->name('patients.documents.download');
        Route::delete('/patients/{patient}/documents/{document}', [PatientDocumentController::class, 'destroy'])
            ->middleware('permission:patients.update')->name('patients.documents.destroy');
    });

    // Doctor-role scoping: linked doctor sees only their own schedule/leave
    Route::get('/my-schedule', [MyScheduleController::class, 'index'])->name('my-schedule');

    // Doctors (registry + schedules, leave, attendance — Phase 2A)
    Route::middleware('permission:doctors.view')->group(function () {
        Route::get('/doctors', [DoctorController::class, 'index'])->name('doctors.index');
        Route::get('/doctors/attendance', [DoctorAttendanceController::class, 'index'])->name('doctors.attendance.index');
        Route::post('/doctors/attendance', [DoctorAttendanceController::class, 'store'])
            ->middleware('permission:doctors.update')->name('doctors.attendance.store');
        Route::post('/doctors', [DoctorController::class, 'store'])
            ->middleware('permission:doctors.create')->name('doctors.store');
        Route::get('/doctors/{doctor}', [DoctorController::class, 'show'])->name('doctors.show');
        Route::put('/doctors/{doctor}', [DoctorController::class, 'update'])
            ->middleware('permission:doctors.update')->name('doctors.update');
        Route::delete('/doctors/{doctor}', [DoctorController::class, 'destroy'])
            ->middleware('permission:doctors.delete')->name('doctors.destroy');
        // Availability schedules
        Route::get('/doctors/{doctor}/schedule', [DoctorScheduleController::class, 'index'])->name('doctors.schedule.index');
        Route::post('/doctors/{doctor}/schedule', [DoctorScheduleController::class, 'store'])
            ->middleware('permission:doctors.update')->name('doctors.schedule.store');
        Route::delete('/doctors/{doctor}/schedule/{schedule}', [DoctorScheduleController::class, 'destroy'])
            ->middleware('permission:doctors.update')->name('doctors.schedule.destroy');
        // Leave (request: admin or the doctor; approval checked in controller)
        Route::post('/doctors/{doctor}/leaves', [DoctorLeaveController::class, 'store'])->name('doctors.leaves.store');
        Route::post('/doctors/{doctor}/leaves/{leave}/approve', [DoctorLeaveController::class, 'approve'])->name('doctors.leaves.approve');
        Route::post('/doctors/{doctor}/leaves/{leave}/reject', [DoctorLeaveController::class, 'reject'])->name('doctors.leaves.reject');
    });

    // A linked doctor can request their own leave without doctors.view
    Route::post('/my-leaves', function (\Illuminate\Http\Request $request) {
        $doctor = $request->user()->doctorProfile;
        abort_unless($doctor, 403);

        return app(DoctorLeaveController::class)->store($request, $doctor);
    })->name('my-leaves.store');

    // Users & roles
    Route::middleware('permission:users.view')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])
            ->middleware('permission:users.create')->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->middleware('permission:users.update')->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->middleware('permission:users.delete')->name('users.destroy');
    });
    Route::get('/roles', [AdminMiscController::class, 'roles'])
        ->middleware('permission:roles.view')->name('roles.index');

    // Notifications
    Route::middleware('permission:notifications.view')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->middleware('permission:notifications.update')->name('notifications.read');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->middleware('permission:notifications.update')->name('notifications.readAll');
    });

    // Audit logs
    Route::get('/audit-logs', [AdminMiscController::class, 'audit'])
        ->middleware('permission:audit.view')->name('audit.index');

    // Settings
    Route::middleware('permission:settings.view')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingsController::class, 'update'])
            ->middleware('permission:settings.update')->name('settings.update');
    });

    // Future module placeholder pages (professional "Phase X" screens)
    foreach (array_keys(Menu::modules()) as $module) {
        Route::get("/modules/{$module}", PlaceholderController::class)
            ->middleware("permission:{$module}.view")
            ->defaults('module', $module)
            ->name("module.{$module}");
    }
});

require __DIR__.'/auth.php';

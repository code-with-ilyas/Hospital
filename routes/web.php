<?php

use App\Http\Controllers\AdmissionController;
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
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OpdController;
use App\Http\Controllers\PlaceholderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WardController;
use App\Http\Controllers\EmergencyController;
use App\Http\Controllers\NursingController;
use App\Http\Controllers\PharmacyController;
use App\Http\Controllers\LabController;
use App\Http\Controllers\OtController;
use App\Http\Controllers\RadiologyController;
use App\Http\Controllers\AccountsController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingServiceController;
use App\Http\Controllers\HrController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\AmbulanceController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\Portal\PortalAuthController;
use App\Http\Controllers\Portal\PortalController;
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

    // Appointments (Phase 2B) — slots, double-booking protection, waiting list
    Route::middleware('permission:appointments.view')->group(function () {
        Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
        Route::get('/appointments/calendar', [AppointmentController::class, 'calendar'])->name('appointments.calendar');
        Route::get('/appointments/slots', [AppointmentController::class, 'slots'])->name('appointments.slots');
        Route::get('/appointments/create', [AppointmentController::class, 'create'])
            ->middleware('permission:appointments.create')->name('appointments.create');
        Route::post('/appointments', [AppointmentController::class, 'store'])
            ->middleware('permission:appointments.create')->name('appointments.store');
        Route::post('/appointments/waitlist', [AppointmentController::class, 'waitlistStore'])
            ->middleware('permission:appointments.create')->name('appointments.waitlist.store');
        Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])
            ->middleware('permission:appointments.update')->name('appointments.confirm');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
            ->middleware('permission:appointments.update')->name('appointments.cancel');
        Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])
            ->middleware('permission:appointments.update')->name('appointments.noShow');
        Route::get('/appointments/{appointment}/reschedule', [AppointmentController::class, 'rescheduleForm'])
            ->middleware('permission:appointments.update')->name('appointments.reschedule.form');
        Route::post('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
            ->middleware('permission:appointments.update')->name('appointments.reschedule');
        Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])
            ->middleware('permission:appointments.update')->name('appointments.checkIn');
        Route::post('/appointments/waitlist/{waitlist}/book', [AppointmentController::class, 'waitlistBook'])
            ->middleware('permission:appointments.update')->name('appointments.waitlist.book');
        Route::delete('/appointments/waitlist/{waitlist}', [AppointmentController::class, 'waitlistDestroy'])
            ->middleware('permission:appointments.update')->name('appointments.waitlist.destroy');
    });

    // OPD (Phase 2B) — tokens, queue, consultation, prescriptions, OPD billing hook
    Route::middleware('permission:opd.view')->group(function () {
        Route::get('/opd', [OpdController::class, 'index'])->name('opd.index');
        Route::post('/opd/walk-in', [OpdController::class, 'walkIn'])
            ->middleware('permission:opd.create')->name('opd.walkIn');
        Route::get('/opd/{visit}/consultation', [OpdController::class, 'consultation'])->name('opd.consultation');
        Route::post('/opd/{visit}/call-next', [OpdController::class, 'callNext'])
            ->middleware('permission:opd.update')->name('opd.callNext');
        Route::post('/opd/{visit}/vitals', [OpdController::class, 'saveVitals'])
            ->middleware('permission:opd.update')->name('opd.vitals');
        Route::post('/opd/{visit}/consultation', [OpdController::class, 'saveConsultation'])
            ->middleware('permission:opd.update')->name('opd.consultation.save');
        Route::post('/opd/{visit}/complete', [OpdController::class, 'complete'])
            ->middleware('permission:opd.update')->name('opd.complete');
        Route::post('/opd/{visit}/cancel', [OpdController::class, 'cancelVisit'])
            ->middleware('permission:opd.update')->name('opd.cancel');
        Route::get('/opd/{visit}/prescription', [OpdController::class, 'prescriptionPrint'])->name('opd.prescription.print');
        Route::get('/opd/{visit}/prescription/pdf', [OpdController::class, 'prescriptionPdf'])->name('opd.prescription.pdf');
        Route::get('/opd/{visit}/receipt', [OpdController::class, 'receipt'])->name('opd.receipt');
        Route::post('/opd/{visit}/payment', [OpdController::class, 'collectPayment'])
            ->middleware('permission:opd.update|billing.update')->name('opd.payment');
    });

    // Wards & Beds (Phase 3A) — bed board, ward/bed management
    Route::middleware('permission:wards.view')->group(function () {
        Route::get('/wards', [WardController::class, 'index'])->name('wards.index');
        Route::get('/wards/manage', [WardController::class, 'manage'])->name('wards.manage');
        Route::get('/wards/create', [WardController::class, 'create'])
            ->middleware('permission:wards.create')->name('wards.create');
        Route::post('/wards', [WardController::class, 'store'])
            ->middleware('permission:wards.create')->name('wards.store');
        Route::get('/wards/{ward}/edit', [WardController::class, 'edit'])
            ->middleware('permission:wards.update')->name('wards.edit');
        Route::put('/wards/{ward}', [WardController::class, 'update'])
            ->middleware('permission:wards.update')->name('wards.update');
        Route::delete('/wards/{ward}', [WardController::class, 'destroy'])
            ->middleware('permission:wards.delete')->name('wards.destroy');
        // Beds
        Route::post('/wards/{ward}/beds', [WardController::class, 'storeBed'])
            ->middleware('permission:wards.create')->name('beds.store');
        Route::get('/beds/{bed}/edit', [WardController::class, 'editBed'])
            ->middleware('permission:wards.update')->name('beds.edit');
        Route::put('/beds/{bed}', [WardController::class, 'updateBed'])
            ->middleware('permission:wards.update')->name('beds.update');
        Route::delete('/beds/{bed}', [WardController::class, 'destroyBed'])
            ->middleware('permission:wards.delete')->name('beds.destroy');
        // Cleaning → Available one-click: ward staff + nurses (ipd.update)
        Route::post('/beds/{bed}/mark-available', [WardController::class, 'markAvailable'])
            ->middleware('permission:wards.update|ipd.update')->name('beds.markAvailable');
    });

    // Admissions / IPD (Phase 3A) — admit, transfer, discharge
    Route::middleware('permission:ipd.view')->group(function () {
        Route::get('/admissions', [AdmissionController::class, 'index'])->name('admissions.index');
        Route::get('/admissions/available-beds', [AdmissionController::class, 'availableBeds'])->name('admissions.availableBeds');
        Route::get('/admissions/create', [AdmissionController::class, 'create'])
            ->middleware('permission:ipd.create')->name('admissions.create');
        Route::post('/admissions', [AdmissionController::class, 'store'])
            ->middleware('permission:ipd.create')->name('admissions.store');
        Route::get('/admissions/{admission}', [AdmissionController::class, 'show'])->name('admissions.show');
        Route::post('/admissions/{admission}/status', [AdmissionController::class, 'updateStatus'])
            ->middleware('permission:ipd.update')->name('admissions.status');
        Route::get('/admissions/{admission}/transfer', [AdmissionController::class, 'transferForm'])
            ->middleware('permission:ipd.transfer')->name('admissions.transfer.form');
        Route::post('/admissions/{admission}/transfer', [AdmissionController::class, 'transfer'])
            ->middleware('permission:ipd.transfer')->name('admissions.transfer');
        Route::get('/admissions/{admission}/discharge', [AdmissionController::class, 'dischargeForm'])
            ->middleware('permission:ipd.discharge')->name('admissions.discharge.form');
        Route::post('/admissions/{admission}/discharge', [AdmissionController::class, 'discharge'])
            ->middleware('permission:ipd.discharge')->name('admissions.discharge');
        Route::post('/admissions/{admission}/cancel', [AdmissionController::class, 'cancel'])
            ->middleware('permission:ipd.update')->name('admissions.cancel');
        Route::get('/admissions/{admission}/summary', [AdmissionController::class, 'summary'])->name('admissions.summary');
        Route::get('/admissions/{admission}/summary/pdf', [AdmissionController::class, 'summaryPdf'])->name('admissions.summary.pdf');
    });


    // Emergency & Triage (Phase 3B) — quick registration, queue, dispositions
    Route::middleware('permission:emergency.view')->group(function () {
        Route::get('/emergency', [EmergencyController::class, 'index'])->name('emergency.index');
        Route::get('/emergency/lookup-phone', [EmergencyController::class, 'lookupPhone'])
            ->middleware('permission:emergency.create')->name('emergency.lookupPhone');
        Route::post('/emergency', [EmergencyController::class, 'store'])
            ->middleware('permission:emergency.create')->name('emergency.store');
        Route::get('/emergency/{visit}', [EmergencyController::class, 'show'])->name('emergency.show');
        Route::post('/emergency/{visit}/start-treatment', [EmergencyController::class, 'startTreatment'])
            ->middleware('permission:emergency.update')->name('emergency.startTreatment');
        Route::post('/emergency/{visit}/assign-doctor', [EmergencyController::class, 'assignDoctor'])
            ->middleware('permission:emergency.update')->name('emergency.assignDoctor');
        Route::post('/emergency/{visit}/notes', [EmergencyController::class, 'addNote'])
            ->middleware('permission:emergency.update')->name('emergency.notes.store');
        Route::post('/emergency/{visit}/admit', [EmergencyController::class, 'admit'])
            ->middleware('permission:emergency.disposition|ipd.create')->name('emergency.admit');
        Route::post('/emergency/{visit}/send-to-opd', [EmergencyController::class, 'sendToOpd'])
            ->middleware('permission:emergency.disposition')->name('emergency.sendToOpd');
        Route::post('/emergency/{visit}/close', [EmergencyController::class, 'close'])
            ->middleware('permission:emergency.disposition')->name('emergency.close');
        Route::get('/emergency/{visit}/convert', [EmergencyController::class, 'convertForm'])
            ->middleware('permission:emergency.update')->name('emergency.convert.form');
        Route::post('/emergency/{visit}/convert', [EmergencyController::class, 'convert'])
            ->middleware('permission:emergency.update')->name('emergency.convert');
    });

    // Nursing + doctor IPD care (Phase 3B) — vitals are immutable (no update/delete routes)
    Route::middleware('permission:nursing.view')->group(function () {
        Route::get('/nursing', [NursingController::class, 'ward'])->name('nursing.ward');
        Route::get('/nursing/my-patients', [NursingController::class, 'doctorPatients'])
            ->middleware('permission:orders.view')->name('nursing.doctor');
        Route::post('/nursing/handover', [NursingController::class, 'storeWardHandover'])
            ->middleware('permission:nursing.record')->name('nursing.handover.store');
        Route::post('/admissions/{admission}/vitals', [NursingController::class, 'storeVital'])
            ->middleware('permission:nursing.record')->name('nursing.vitals.store');
        Route::post('/admissions/{admission}/nursing-notes', [NursingController::class, 'storeNote'])
            ->middleware('permission:nursing.record')->name('nursing.notes.store');
        Route::post('/admissions/{admission}/intake-output', [NursingController::class, 'storeIntakeOutput'])
            ->middleware('permission:nursing.record')->name('nursing.intakeOutput.store');
        Route::post('/admissions/{admission}/handover', [NursingController::class, 'storeHandover'])
            ->middleware('permission:nursing.record')->name('nursing.admissionHandover.store');
        Route::post('/mar/{dose}/mark', [NursingController::class, 'markDose'])
            ->middleware('permission:nursing.record')->name('nursing.mar.mark');
        Route::post('/admissions/{admission}/orders', [NursingController::class, 'storeOrder'])
            ->middleware('permission:orders.create')->name('orders.store');
        Route::post('/orders/{order}/stop', [NursingController::class, 'stopOrder'])
            ->middleware('permission:orders.update')->name('orders.stop');
        Route::post('/admissions/{admission}/progress-notes', [NursingController::class, 'storeProgressNote'])
            ->middleware('permission:orders.create')->name('orders.progressNotes.store');
    });

    // Pharmacy (Phase 4A) — FEFO dispensing, expired batches blocked,
    // allergy gate, stock adjustments. Doctors view stock only
    // (pharmacy.view); dispensing needs pharmacy.dispense.
    Route::middleware('permission:pharmacy.view')->group(function () {
        Route::get('/pharmacy', [PharmacyController::class, 'index'])->name('pharmacy.index');
        Route::get('/pharmacy/medicines', [PharmacyController::class, 'medicines'])->name('pharmacy.medicines');
        Route::post('/pharmacy/medicines', [PharmacyController::class, 'storeMedicine'])
            ->middleware('permission:pharmacy.create')->name('pharmacy.medicines.store');
        Route::put('/pharmacy/medicines/{medicine}', [PharmacyController::class, 'updateMedicine'])
            ->middleware('permission:pharmacy.update')->name('pharmacy.medicines.update');
        Route::delete('/pharmacy/medicines/{medicine}', [PharmacyController::class, 'destroyMedicine'])
            ->middleware('permission:pharmacy.delete')->name('pharmacy.medicines.destroy');
        Route::get('/pharmacy/stock', [PharmacyController::class, 'stock'])->name('pharmacy.stock');
        Route::post('/pharmacy/stock', [PharmacyController::class, 'storeBatch'])
            ->middleware('permission:pharmacy.create')->name('pharmacy.stock.store');
        Route::post('/pharmacy/stock/{batch}/adjust', [PharmacyController::class, 'adjustBatch'])
            ->middleware('permission:pharmacy.adjust')->name('pharmacy.stock.adjust');
        Route::get('/pharmacy/dispense/rx/{item}', [PharmacyController::class, 'dispenseRxForm'])
            ->middleware('permission:pharmacy.dispense')->name('pharmacy.dispense.rx');
        Route::post('/pharmacy/dispense/rx/{item}', [PharmacyController::class, 'dispenseRx'])
            ->middleware('permission:pharmacy.dispense')->name('pharmacy.dispense.rx.store');
        Route::get('/pharmacy/dispense/order/{order}', [PharmacyController::class, 'dispenseOrderForm'])
            ->middleware('permission:pharmacy.dispense')->name('pharmacy.dispense.order');
        Route::post('/pharmacy/dispense/order/{order}', [PharmacyController::class, 'dispenseOrder'])
            ->middleware('permission:pharmacy.dispense')->name('pharmacy.dispense.order.store');
        Route::get('/pharmacy/walk-in', [PharmacyController::class, 'walkInForm'])
            ->middleware('permission:pharmacy.dispense')->name('pharmacy.walkIn');
        Route::post('/pharmacy/walk-in', [PharmacyController::class, 'walkInStore'])
            ->middleware('permission:pharmacy.dispense')->name('pharmacy.walkIn.store');
        Route::get('/pharmacy/patient-search', [PharmacyController::class, 'patientSearch'])->name('pharmacy.patientSearch');
        Route::get('/pharmacy/bills/{bill}', [PharmacyController::class, 'billShow'])->name('pharmacy.bills.show');
        Route::get('/pharmacy/bills/{bill}/label', [PharmacyController::class, 'billLabel'])->name('pharmacy.bills.label');
    });

    // Laboratory (Phase 4A) — orders → sample → results → Pathologist
    // verification. lab.verify is Pathologist-only; unverified results are
    // invisible to doctors at query level.
    Route::middleware('permission:lab.view')->group(function () {
        Route::get('/lab', [LabController::class, 'index'])->name('lab.index');
        Route::get('/lab/orders/create', [LabController::class, 'createOrder'])
            ->middleware('permission:lab.create')->name('lab.orders.create');
        Route::post('/lab/orders', [LabController::class, 'storeOrder'])
            ->middleware('permission:lab.create')->name('lab.orders.store');
        Route::post('/lab/requests/{opdRequest}/convert', [LabController::class, 'convertOpdRequest'])
            ->middleware('permission:lab.create')->name('lab.requests.convert');
        Route::get('/lab/orders/{order}', [LabController::class, 'showOrder'])->name('lab.orders.show');
        Route::post('/lab/orders/{order}/items/{item}/collect', [LabController::class, 'collect'])
            ->middleware('permission:lab.collect')->name('lab.items.collect');
        Route::post('/lab/orders/{order}/items/{item}/process', [LabController::class, 'process'])
            ->middleware('permission:lab.collect')->name('lab.items.process');
        Route::post('/lab/orders/{order}/items/{item}/results', [LabController::class, 'enterResults'])
            ->middleware('permission:lab.results')->name('lab.items.results');
        Route::post('/lab/orders/{order}/items/{item}/verify', [LabController::class, 'verify'])
            ->middleware('permission:lab.verify')->name('lab.items.verify');
        Route::post('/lab/orders/{order}/items/{item}/send-back', [LabController::class, 'sendBack'])
            ->middleware('permission:lab.verify')->name('lab.items.sendBack');
        Route::get('/lab/items/{item}/label', [LabController::class, 'label'])
            ->middleware('permission:lab.collect')->name('lab.items.label');
        Route::get('/lab/orders/{order}/report', [LabController::class, 'report'])->name('lab.orders.report');
        Route::get('/lab/orders/{order}/report/pdf', [LabController::class, 'reportPdf'])->name('lab.orders.report.pdf');
        // Test catalog + reference ranges
        Route::get('/lab/tests', [LabController::class, 'tests'])->name('lab.tests');
        Route::post('/lab/tests', [LabController::class, 'storeTest'])
            ->middleware('permission:lab.create')->name('lab.tests.store');
        Route::get('/lab/tests/{test}/edit', [LabController::class, 'editTest'])
            ->middleware('permission:lab.update')->name('lab.tests.edit');
        Route::put('/lab/tests/{test}', [LabController::class, 'updateTest'])
            ->middleware('permission:lab.update')->name('lab.tests.update');
        Route::delete('/lab/tests/{test}', [LabController::class, 'destroyTest'])
            ->middleware('permission:lab.delete')->name('lab.tests.destroy');
        Route::post('/lab/tests/{test}/parameters', [LabController::class, 'storeParameter'])
            ->middleware('permission:lab.update')->name('lab.tests.parameters.store');
        Route::delete('/lab/tests/{test}/parameters/{parameter}', [LabController::class, 'destroyParameter'])
            ->middleware('permission:lab.update')->name('lab.tests.parameters.destroy');
        Route::post('/lab/tests/{test}/parameters/{parameter}/ranges', [LabController::class, 'storeRange'])
            ->middleware('permission:lab.update')->name('lab.tests.ranges.store');
        Route::delete('/lab/tests/{test}/parameters/{parameter}/ranges/{range}', [LabController::class, 'destroyRange'])
            ->middleware('permission:lab.update')->name('lab.tests.ranges.destroy');
    });

    // Phase 4B — Radiology: verified-only reports/images. radiology.verify
    // is Radiologist-only; the technician performs + uploads; reception
    // schedules room slots. Study images live on the PRIVATE disk and are
    // served only by the authorized image route below.
    Route::middleware('permission:radiology.view')->group(function () {
        Route::get('/radiology', [RadiologyController::class, 'index'])->name('radiology.index');
        Route::get('/radiology/studies/create', [RadiologyController::class, 'create'])
            ->middleware('permission:radiology.create')->name('radiology.studies.create');
        Route::post('/radiology/studies', [RadiologyController::class, 'store'])
            ->middleware('permission:radiology.create')->name('radiology.studies.store');
        Route::post('/radiology/requests/{opdRequest}/convert', [RadiologyController::class, 'convertOpdRequest'])
            ->middleware('permission:radiology.create|radiology.schedule')->name('radiology.requests.convert');
        Route::get('/radiology/studies/{study}', [RadiologyController::class, 'show'])->name('radiology.studies.show');
        Route::post('/radiology/studies/{study}/schedule', [RadiologyController::class, 'schedule'])
            ->middleware('permission:radiology.schedule')->name('radiology.studies.schedule');
        Route::post('/radiology/studies/{study}/perform', [RadiologyController::class, 'perform'])
            ->middleware('permission:radiology.perform')->name('radiology.studies.perform');
        Route::post('/radiology/studies/{study}/images', [RadiologyController::class, 'uploadImage'])
            ->middleware('permission:radiology.perform')->name('radiology.studies.images.store');
        Route::delete('/radiology/studies/{study}/images/{image}', [RadiologyController::class, 'deleteImage'])
            ->middleware('permission:radiology.perform')->name('radiology.studies.images.destroy');
        Route::post('/radiology/studies/{study}/report', [RadiologyController::class, 'saveReport'])
            ->middleware('permission:radiology.report')->name('radiology.studies.report.save');
        Route::post('/radiology/studies/{study}/verify', [RadiologyController::class, 'verify'])
            ->middleware('permission:radiology.verify')->name('radiology.studies.verify');
        Route::post('/radiology/studies/{study}/send-back', [RadiologyController::class, 'sendBack'])
            ->middleware('permission:radiology.verify')->name('radiology.studies.sendBack');
        Route::post('/radiology/studies/{study}/cancel', [RadiologyController::class, 'cancel'])
            ->middleware('permission:radiology.schedule')->name('radiology.studies.cancel');
        Route::get('/radiology/studies/{study}/report', [RadiologyController::class, 'report'])->name('radiology.studies.report');
        Route::get('/radiology/studies/{study}/report/pdf', [RadiologyController::class, 'reportPdf'])->name('radiology.studies.report.pdf');

        // Investigation catalog
        Route::get('/radiology/investigations', [RadiologyController::class, 'investigations'])->name('radiology.investigations');
        Route::post('/radiology/investigations', [RadiologyController::class, 'storeInvestigation'])
            ->middleware('permission:radiology.create')->name('radiology.investigations.store');
        Route::get('/radiology/investigations/{investigation}/edit', [RadiologyController::class, 'editInvestigation'])
            ->middleware('permission:radiology.update')->name('radiology.investigations.edit');
        Route::put('/radiology/investigations/{investigation}', [RadiologyController::class, 'updateInvestigation'])
            ->middleware('permission:radiology.update')->name('radiology.investigations.update');
        Route::delete('/radiology/investigations/{investigation}', [RadiologyController::class, 'destroyInvestigation'])
            ->middleware('permission:radiology.delete')->name('radiology.investigations.destroy');
    });

    // Phase 4B — Operation Theatre: ot.schedule (OT Manager) books with a
    // DB-level overlap guard; nurses tick the checklist; the surgeon
    // records findings on completion (ot.record).
    Route::middleware('permission:ot.view')->group(function () {
        Route::get('/ot', [OtController::class, 'index'])->name('ot.index');
        Route::get('/ot/surgeries/create', [OtController::class, 'create'])
            ->middleware('permission:ot.schedule')->name('ot.surgeries.create');
        Route::post('/ot/surgeries', [OtController::class, 'store'])
            ->middleware('permission:ot.schedule')->name('ot.surgeries.store');
        Route::get('/ot/surgeries/{surgery}', [OtController::class, 'show'])->name('ot.surgeries.show');
        Route::post('/ot/surgeries/{surgery}/checklist', [OtController::class, 'checklist'])
            ->middleware('permission:ot.checklist|ot.schedule')->name('ot.surgeries.checklist');
        Route::post('/ot/surgeries/{surgery}/start', [OtController::class, 'start'])
            ->middleware('permission:ot.record|ot.schedule')->name('ot.surgeries.start');
        Route::post('/ot/surgeries/{surgery}/complete', [OtController::class, 'complete'])
            ->middleware('permission:ot.record')->name('ot.surgeries.complete');
        Route::post('/ot/surgeries/{surgery}/cancel', [OtController::class, 'cancel'])
            ->middleware('permission:ot.schedule')->name('ot.surgeries.cancel');
        Route::post('/ot/surgeries/{surgery}/reschedule', [OtController::class, 'reschedule'])
            ->middleware('permission:ot.schedule')->name('ot.surgeries.reschedule');

        Route::post('/ot/theatres', [OtController::class, 'storeTheatre'])
            ->middleware('permission:ot.create')->name('ot.theatres.store');
        Route::put('/ot/theatres/{theatre}', [OtController::class, 'updateTheatre'])
            ->middleware('permission:ot.update')->name('ot.theatres.update');
        Route::delete('/ot/theatres/{theatre}', [OtController::class, 'destroyTheatre'])
            ->middleware('permission:ot.delete')->name('ot.theatres.destroy');
    });


    // Billing + Accounts (Phase 5A) — unified invoices, payments, discounts,
    // refunds/void, advances, expenses and cashier day closing. Doctors get
    // billing.view only and are scoped to their own patients in the
    // controller; collect/manage/discount_approve/void/refund are separate.
    Route::middleware('permission:billing.view')->group(function () {
        Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
        Route::get('/billing/create', [BillingController::class, 'create'])
            ->middleware('permission:billing.create')->name('billing.create');
        Route::post('/billing', [BillingController::class, 'store'])
            ->middleware('permission:billing.create')->name('billing.store');
        Route::get('/billing/encounters', [BillingController::class, 'encounters'])
            ->middleware('permission:billing.create')->name('billing.encounters');
        Route::get('/billing/preview-charges', [BillingController::class, 'previewCharges'])
            ->middleware('permission:billing.create')->name('billing.previewCharges');
        Route::get('/billing/baqaya', [BillingController::class, 'baqaya'])
            ->middleware('permission:billing.collect|billing.manage')->name('billing.baqaya');
        Route::get('/billing/patients/{patient}/ledger', [BillingController::class, 'ledger'])->name('billing.ledger');
        Route::post('/billing/advances', [BillingController::class, 'storeAdvance'])
            ->middleware('permission:billing.collect')->name('billing.advances.store');

        Route::get('/billing/invoices/{invoice}', [BillingController::class, 'show'])->name('billing.show');
        Route::post('/billing/invoices/{invoice}/collect-charges', [BillingController::class, 'collectCharges'])
            ->middleware('permission:billing.create|billing.manage')->name('billing.collectCharges');
        Route::post('/billing/invoices/{invoice}/charges', [BillingController::class, 'storeCharge'])
            ->middleware('permission:billing.create|billing.manage')->name('billing.charges.store');
        Route::delete('/billing/invoices/{invoice}/charges/{charge}', [BillingController::class, 'destroyCharge'])
            ->middleware('permission:billing.create|billing.manage')->name('billing.charges.destroy');
        Route::post('/billing/invoices/{invoice}/discount', [BillingController::class, 'storeDiscount'])
            ->middleware('permission:billing.collect|billing.manage|billing.discount_approve')->name('billing.discount.store');
        Route::post('/billing/discount-requests/{discountRequest}/approve', [BillingController::class, 'approveDiscount'])
            ->middleware('permission:billing.discount_approve')->name('billing.discount.approve');
        Route::post('/billing/discount-requests/{discountRequest}/reject', [BillingController::class, 'rejectDiscount'])
            ->middleware('permission:billing.discount_approve')->name('billing.discount.reject');
        Route::post('/billing/invoices/{invoice}/payments', [BillingController::class, 'storePayment'])
            ->middleware('permission:billing.collect')->name('billing.payments.store');
        Route::post('/billing/invoices/{invoice}/advances/apply', [BillingController::class, 'applyAdvance'])
            ->middleware('permission:billing.collect')->name('billing.advances.apply');
        Route::post('/billing/invoices/{invoice}/refunds', [BillingController::class, 'storeRefund'])
            ->middleware('permission:billing.refund')->name('billing.refunds.store');
        Route::post('/billing/invoices/{invoice}/void', [BillingController::class, 'void'])
            ->middleware('permission:billing.void')->name('billing.void');
        Route::get('/billing/invoices/{invoice}/print', [BillingController::class, 'print'])->name('billing.print');
        Route::get('/billing/invoices/{invoice}/pdf', [BillingController::class, 'pdf'])->name('billing.pdf');
        Route::get('/billing/payments/{payment}/receipt', [BillingController::class, 'receipt'])->name('billing.receipt');
        Route::get('/billing/payments/{payment}/receipt/pdf', [BillingController::class, 'receiptPdf'])->name('billing.receipt.pdf');

        // Services catalog
        Route::get('/billing/services', [BillingServiceController::class, 'index'])->name('billing.services.index');
        Route::post('/billing/services', [BillingServiceController::class, 'store'])
            ->middleware('permission:billing.manage')->name('billing.services.store');
        Route::put('/billing/services/{service}', [BillingServiceController::class, 'update'])
            ->middleware('permission:billing.manage')->name('billing.services.update');
        Route::delete('/billing/services/{service}', [BillingServiceController::class, 'destroy'])
            ->middleware('permission:billing.manage')->name('billing.services.destroy');
    });

    // Accounts (Phase 5A): cashiers close their own day; billing.manage
    // (accountant/admin) records expenses and closes any cashier.
    Route::middleware('permission:billing.collect|billing.manage')->group(function () {
        Route::get('/accounts', [AccountsController::class, 'index'])->name('accounts.index');
        Route::post('/accounts/expenses', [AccountsController::class, 'storeExpense'])
            ->middleware('permission:billing.manage')->name('accounts.expenses.store');
        Route::get('/accounts/expenses/{expense}/receipt', [AccountsController::class, 'expenseReceipt'])
            ->middleware('permission:billing.manage')->name('accounts.expenses.receipt');
        Route::post('/accounts/opening-balances', [AccountsController::class, 'storeOpening'])->name('accounts.opening.store');
        Route::post('/accounts/closings', [AccountsController::class, 'storeClosing'])->name('accounts.closing.store');
    });

    // HR & Staff (Phase 5B): salary/bank data needs hr.salary_view; payroll
    // finalize is HR/Admin, unlock is Admin-only. Doctors reach only their
    // own payslips/performance (controller-scoped, no hr.* permission).
    Route::middleware('permission:hr.view')->group(function () {
        Route::get('/hr', [HrController::class, 'index'])->name('hr.index');
        Route::get('/hr/employees/create', [HrController::class, 'create'])->middleware('permission:hr.create')->name('hr.employees.create');
        Route::post('/hr/employees', [HrController::class, 'store'])->middleware('permission:hr.create')->name('hr.employees.store');
        Route::get('/hr/employees/{employee}', [HrController::class, 'show'])->name('hr.employees.show');
        Route::get('/hr/employees/{employee}/edit', [HrController::class, 'edit'])->middleware('permission:hr.update')->name('hr.employees.edit');
        Route::put('/hr/employees/{employee}', [HrController::class, 'update'])->middleware('permission:hr.update')->name('hr.employees.update');
        Route::delete('/hr/employees/{employee}', [HrController::class, 'destroy'])->middleware('permission:hr.delete')->name('hr.employees.destroy');
        Route::get('/hr/shifts', [HrController::class, 'shifts'])->name('hr.shifts');
        Route::post('/hr/shifts', [HrController::class, 'storeShift'])->middleware('permission:hr.create')->name('hr.shifts.store');
        Route::put('/hr/shifts/{shift}', [HrController::class, 'updateShift'])->middleware('permission:hr.update')->name('hr.shifts.update');
        Route::get('/hr/attendance', [HrController::class, 'attendance'])->middleware('permission:hr.attendance')->name('hr.attendance');
        Route::post('/hr/attendance', [HrController::class, 'storeAttendance'])->middleware('permission:hr.attendance')->name('hr.attendance.store');
        Route::get('/hr/leaves', [HrController::class, 'leaves'])->name('hr.leaves');
        Route::post('/hr/leaves', [HrController::class, 'storeLeave'])->middleware('permission:hr.create')->name('hr.leaves.store');
        Route::post('/hr/leaves/{leave}/approve', [HrController::class, 'approveLeave'])->middleware('permission:hr.leave_approve')->name('hr.leaves.approve');
        Route::post('/hr/leaves/{leave}/reject', [HrController::class, 'rejectLeave'])->middleware('permission:hr.leave_approve')->name('hr.leaves.reject');
        Route::post('/hr/leaves/{leave}/cancel', [HrController::class, 'cancelLeave'])->middleware('permission:hr.leave_approve')->name('hr.leaves.cancel');
    });
    Route::middleware('permission:hr.payroll')->group(function () {
        Route::get('/hr/payroll', [PayrollController::class, 'index'])->name('hr.payroll.index');
        Route::post('/hr/payroll/generate', [PayrollController::class, 'generate'])->name('hr.payroll.generate');
        Route::get('/hr/payroll/{payroll}', [PayrollController::class, 'show'])->name('hr.payroll.show');
        Route::post('/hr/payroll/{payroll}/regenerate', [PayrollController::class, 'regenerate'])->name('hr.payroll.regenerate');
        Route::post('/hr/payroll/{payroll}/adjustments', [PayrollController::class, 'storeAdjustment'])->name('hr.payroll.adjustments.store');
        Route::delete('/hr/payroll/{payroll}/adjustments/{adjustment}', [PayrollController::class, 'destroyAdjustment'])->name('hr.payroll.adjustments.destroy');
        Route::post('/hr/payroll/{payroll}/finalize', [PayrollController::class, 'finalize'])->middleware('permission:hr.payroll_finalize')->name('hr.payroll.finalize');
        Route::post('/hr/payroll/{payroll}/unlock', [PayrollController::class, 'unlock'])->middleware('permission:hr.payroll_unlock')->name('hr.payroll.unlock');
        Route::post('/hr/payslips/{payslip}/pay', [PayrollController::class, 'pay'])->middleware('permission:hr.payroll_pay')->name('hr.payslips.pay');
        Route::post('/hr/advances', [PayrollController::class, 'storeAdvance'])->middleware('permission:hr.advance')->name('hr.advances.store');
    });
    // Payslip print/PDF + own views: HR/Admin via permission, doctors own-only (controller checks).
    Route::get('/hr/payslips/{payslip}/print', [PayrollController::class, 'payslipPrint'])->name('hr.payslips.print');
    Route::get('/hr/payslips/{payslip}/pdf', [PayrollController::class, 'payslipPdf'])->name('hr.payslips.pdf');
    Route::get('/hr/my-payslips', [PayrollController::class, 'myPayslips'])->name('hr.my-payslips');
    Route::get('/hr/doctor-performance', [PayrollController::class, 'doctorPerformance'])->name('hr.doctor-performance');

    // General Inventory (Phase 5B): PO approval, GRN receiving, issuing and
    // adjustments are separate permissions; stock never goes negative.
    Route::middleware('permission:inventory.view')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/report', [InventoryController::class, 'report'])->name('inventory.report');
        Route::get('/inventory/items/create', [InventoryController::class, 'createItem'])->middleware('permission:inventory.create')->name('inventory.items.create');
        Route::post('/inventory/items', [InventoryController::class, 'storeItem'])->middleware('permission:inventory.create')->name('inventory.items.store');
        Route::get('/inventory/items/{item}', [InventoryController::class, 'showItem'])->name('inventory.items.show');
        Route::get('/inventory/items/{item}/edit', [InventoryController::class, 'editItem'])->middleware('permission:inventory.update')->name('inventory.items.edit');
        Route::put('/inventory/items/{item}', [InventoryController::class, 'updateItem'])->middleware('permission:inventory.update')->name('inventory.items.update');
        Route::delete('/inventory/items/{item}', [InventoryController::class, 'destroyItem'])->middleware('permission:inventory.delete')->name('inventory.items.destroy');
        Route::post('/inventory/items/{item}/opening-stock', [InventoryController::class, 'openingStock'])->middleware('permission:inventory.adjust')->name('inventory.items.opening');
        Route::post('/inventory/items/{item}/adjust', [InventoryController::class, 'adjustStock'])->middleware('permission:inventory.adjust')->name('inventory.items.adjust');
        Route::get('/inventory/suppliers', [InventoryController::class, 'suppliers'])->name('inventory.suppliers');
        Route::post('/inventory/suppliers', [InventoryController::class, 'storeSupplier'])->middleware('permission:inventory.create')->name('inventory.suppliers.store');
        Route::put('/inventory/suppliers/{supplier}', [InventoryController::class, 'updateSupplier'])->middleware('permission:inventory.update')->name('inventory.suppliers.update');
        Route::delete('/inventory/suppliers/{supplier}', [InventoryController::class, 'destroySupplier'])->middleware('permission:inventory.delete')->name('inventory.suppliers.destroy');
        Route::get('/inventory/stores', [InventoryController::class, 'stores'])->name('inventory.stores');
        Route::post('/inventory/stores', [InventoryController::class, 'storeStore'])->middleware('permission:inventory.create')->name('inventory.stores.store');
        Route::put('/inventory/stores/{store}', [InventoryController::class, 'updateStore'])->middleware('permission:inventory.update')->name('inventory.stores.update');
        Route::get('/inventory/issues', [InventoryController::class, 'issues'])->name('inventory.issues');
        Route::post('/inventory/issues', [InventoryController::class, 'storeIssue'])->middleware('permission:inventory.issue')->name('inventory.issues.store');
        Route::get('/inventory/issues/{issue}', [InventoryController::class, 'showIssue'])->name('inventory.issues.show');
        Route::post('/inventory/issue-items/{issueItem}/return', [InventoryController::class, 'returnIssueItem'])->middleware('permission:inventory.issue')->name('inventory.issues.return');
        Route::get('/inventory/purchase-orders', [PurchaseOrderController::class, 'index'])->name('inventory.purchase-orders.index');
        Route::get('/inventory/purchase-orders/create', [PurchaseOrderController::class, 'create'])->middleware('permission:inventory.create')->name('inventory.purchase-orders.create');
        Route::post('/inventory/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('permission:inventory.create')->name('inventory.purchase-orders.store');
        Route::get('/inventory/purchase-orders/{order}', [PurchaseOrderController::class, 'show'])->name('inventory.purchase-orders.show');
        Route::get('/inventory/purchase-orders/{order}/edit', [PurchaseOrderController::class, 'edit'])->middleware('permission:inventory.update')->name('inventory.purchase-orders.edit');
        Route::put('/inventory/purchase-orders/{order}', [PurchaseOrderController::class, 'update'])->middleware('permission:inventory.update')->name('inventory.purchase-orders.update');
        Route::post('/inventory/purchase-orders/{order}/submit', [PurchaseOrderController::class, 'submit'])->middleware('permission:inventory.update')->name('inventory.purchase-orders.submit');
        Route::post('/inventory/purchase-orders/{order}/approve', [PurchaseOrderController::class, 'approve'])->middleware('permission:inventory.approve')->name('inventory.purchase-orders.approve');
        Route::post('/inventory/purchase-orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('permission:inventory.approve')->name('inventory.purchase-orders.cancel');
        Route::post('/inventory/purchase-orders/{order}/receive', [PurchaseOrderController::class, 'receive'])->middleware('permission:inventory.receive')->name('inventory.purchase-orders.receive');
        Route::get('/inventory/purchase-orders/{order}/print', [PurchaseOrderController::class, 'print'])->name('inventory.purchase-orders.print');
        Route::get('/inventory/purchase-orders/{order}/pdf', [PurchaseOrderController::class, 'pdf'])->name('inventory.purchase-orders.pdf');
    });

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

    // Notifications (Phase 1 bell)
    Route::middleware('permission:notifications.view')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->middleware('permission:notifications.update')->name('notifications.read');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->middleware('permission:notifications.update')->name('notifications.readAll');
    });

    // Notification Center (Phase 6B): honest log, retry, manual send, templates
    Route::middleware('permission:notifications.view')->group(function () {
        Route::get('/notification-center', [NotificationCenterController::class, 'index'])->name('notifications.center');
        Route::post('/notification-center/send', [NotificationCenterController::class, 'send'])
            ->middleware('permission:notifications.send')->name('notifications.send');
        Route::post('/notification-center/{message}/retry', [NotificationCenterController::class, 'retry'])
            ->middleware('permission:notifications.retry')->name('notifications.retry');
        Route::post('/notification-center/{message}/whatsapp-sent', [NotificationCenterController::class, 'whatsappSent'])
            ->middleware('permission:notifications.send')->name('notifications.whatsappSent');
        Route::post('/notification-center/preferences/{patient}', [NotificationCenterController::class, 'updatePreference'])
            ->middleware('permission:notifications.send')->name('notifications.preference');
        Route::middleware('permission:notifications.templates')->group(function () {
            Route::get('/notification-center/templates', [NotificationCenterController::class, 'templates'])->name('notifications.templates');
            Route::post('/notification-center/templates', [NotificationCenterController::class, 'storeTemplate'])->name('notifications.templates.store');
            Route::put('/notification-center/templates/{template}', [NotificationCenterController::class, 'updateTemplate'])->name('notifications.templates.update');
            Route::delete('/notification-center/templates/{template}', [NotificationCenterController::class, 'destroyTemplate'])->name('notifications.templates.destroy');
        });
    });

    // Audit logs
    Route::get('/audit-logs', [AdminMiscController::class, 'audit'])
        ->middleware('permission:audit.view')->name('audit.index');

    // Reports Center + Analytics (Phase 7) — per-report module checks and
    // the financial restriction live in ReportsController/ReportService;
    // PDF/Excel additionally need reports.export.
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
        Route::get('/reports/analytics', [ReportsController::class, 'analytics'])->name('reports.analytics');
        Route::get('/reports/{report}', [ReportsController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/print', [ReportsController::class, 'print'])->name('reports.print');
        Route::get('/reports/{report}/pdf', [ReportsController::class, 'pdf'])->name('reports.pdf');
        Route::get('/reports/{report}/excel', [ReportsController::class, 'excel'])->name('reports.excel');
    });

    // Backups (Phase 7) — private-disk zips; restore is admin-only and
    // always takes a pre-restore safety backup first.
    Route::middleware('permission:backups.view')->group(function () {
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])
            ->middleware('permission:backups.create')->name('backups.store');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::get('/backups/{backup}/restore', [BackupController::class, 'restoreForm'])
            ->middleware('permission:backups.restore')->name('backups.restore.form');
        Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])
            ->middleware('permission:backups.restore')->name('backups.restore');
    });

    // Settings
    Route::middleware('permission:settings.view')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingsController::class, 'update'])
            ->middleware('permission:settings.update')->name('settings.update');
    });

    // Ambulance (Phase 6A) — fleet, dispatch, trip lifecycle, charges to
    // the Phase 5 bill. dispatch takes calls/assigns; trip.update moves
    // trips; manage runs fleet/rates/maintenance-fit.
    Route::middleware('permission:ambulance.view')->group(function () {
        Route::get('/ambulance', [AmbulanceController::class, 'index'])->name('ambulance.index');
        Route::get('/ambulance/trips/{trip}', [AmbulanceController::class, 'show'])->name('ambulance.trips.show');
        Route::post('/ambulance', [AmbulanceController::class, 'storeAmbulance'])
            ->middleware('permission:ambulance.manage')->name('ambulance.store');
        Route::put('/ambulance/{ambulance}', [AmbulanceController::class, 'updateAmbulance'])
            ->middleware('permission:ambulance.manage')->name('ambulance.update');
        Route::post('/ambulance/rates', [AmbulanceController::class, 'updateRates'])
            ->middleware('permission:ambulance.manage')->name('ambulance.rates.update');
        Route::post('/ambulance/trips', [AmbulanceController::class, 'storeTrip'])
            ->middleware('permission:ambulance.dispatch')->name('ambulance.trips.store');
        Route::post('/ambulance/trips/{trip}/dispatch', [AmbulanceController::class, 'dispatch'])
            ->middleware('permission:ambulance.dispatch')->name('ambulance.trips.dispatch');
        Route::post('/ambulance/trips/{trip}/progress', [AmbulanceController::class, 'progress'])
            ->middleware('permission:ambulance.trip.update')->name('ambulance.trips.progress');
        Route::post('/ambulance/trips/{trip}/cancel', [AmbulanceController::class, 'cancel'])
            ->middleware('permission:ambulance.dispatch|ambulance.trip.update')->name('ambulance.trips.cancel');
        Route::post('/ambulance/trips/{trip}/attach-patient', [AmbulanceController::class, 'attachPatient'])
            ->middleware('permission:ambulance.dispatch|ambulance.trip.update')->name('ambulance.trips.attachPatient');
        Route::post('/ambulance/trips/{trip}/waive-charge', [AmbulanceController::class, 'waiveCharge'])
            ->middleware('permission:billing.collect|billing.manage')->name('ambulance.trips.waiveCharge');
        Route::post('/ambulance/maintenance', [AmbulanceController::class, 'storeMaintenance'])
            ->middleware('permission:ambulance.manage|ambulance.trip.update')->name('ambulance.maintenance.store');
        Route::post('/ambulance/maintenance/{maintenance}/fit', [AmbulanceController::class, 'markFit'])
            ->middleware('permission:ambulance.manage')->name('ambulance.maintenance.fit');
        Route::post('/ambulance/fuel', [AmbulanceController::class, 'storeFuel'])
            ->middleware('permission:ambulance.manage|ambulance.trip.update')->name('ambulance.fuel.store');
    });

    // Insurance (Phase 6A) — companies, policies, claims on finalized
    // Phase 5 invoices. claim.decide is Admin-only; claim.pay records
    // company money. Documents are private-disk only.
    Route::middleware('permission:insurance.view')->group(function () {
        Route::get('/insurance', [InsuranceController::class, 'index'])->name('insurance.index');
        Route::get('/insurance/claims/{claim}', [InsuranceController::class, 'show'])->name('insurance.claims.show');
        Route::post('/insurance/companies', [InsuranceController::class, 'storeCompany'])
            ->middleware('permission:insurance.manage')->name('insurance.companies.store');
        Route::put('/insurance/companies/{company}', [InsuranceController::class, 'updateCompany'])
            ->middleware('permission:insurance.manage')->name('insurance.companies.update');
        Route::post('/insurance/policies', [InsuranceController::class, 'storePolicy'])
            ->middleware('permission:insurance.manage')->name('insurance.policies.store');
        Route::put('/insurance/policies/{policy}', [InsuranceController::class, 'updatePolicy'])
            ->middleware('permission:insurance.manage')->name('insurance.policies.update');
        Route::post('/insurance/claims', [InsuranceController::class, 'storeClaim'])
            ->middleware('permission:insurance.manage')->name('insurance.claims.store');
        Route::post('/insurance/claims/{claim}/submit', [InsuranceController::class, 'submitClaim'])
            ->middleware('permission:insurance.manage')->name('insurance.claims.submit');
        Route::post('/insurance/claims/{claim}/approve', [InsuranceController::class, 'approveClaim'])
            ->middleware('permission:insurance.claim.decide')->name('insurance.claims.approve');
        Route::post('/insurance/claims/{claim}/reject', [InsuranceController::class, 'rejectClaim'])
            ->middleware('permission:insurance.claim.decide')->name('insurance.claims.reject');
        Route::post('/insurance/claims/{claim}/cancel', [InsuranceController::class, 'cancelClaim'])
            ->middleware('permission:insurance.manage')->name('insurance.claims.cancel');
        Route::post('/insurance/claims/{claim}/payments', [InsuranceController::class, 'recordPayment'])
            ->middleware('permission:insurance.claim.pay')->name('insurance.claims.payments.store');
        Route::post('/insurance/claims/{claim}/documents', [InsuranceController::class, 'storeDocument'])
            ->middleware('permission:insurance.manage')->name('insurance.claims.documents.store');
        Route::get('/insurance/documents/{document}/download', [InsuranceController::class, 'downloadDocument'])
            ->name('insurance.documents.download');
        Route::delete('/insurance/documents/{document}', [InsuranceController::class, 'destroyDocument'])
            ->middleware('permission:insurance.manage')->name('insurance.documents.destroy');
    });

    // Future module placeholder pages (professional "Phase X" screens)
    foreach (array_keys(Menu::modules()) as $module) {
        Route::get("/modules/{$module}", PlaceholderController::class)
            ->middleware("permission:{$module}.view")
            ->defaults('module', $module)
            ->name("module.{$module}");
    }
});

// Private radiology study images: deliberately OUTSIDE the auth group so
// the controller answers a hard 403 for guests/unauthorized roles (no
// login redirect, no file leak) and streams the file only for permitted
// users — verified-only before release.
Route::get('/radiology/studies/{study}/images/{image}', [RadiologyController::class, 'image'])
    ->name('radiology.studies.images.show');

// Patient Portal (Phase 6B) — MR + phone OTP login, dedicated portal
// session (portal.auth). Completely separate from staff auth: a staff
// session never opens the portal and a portal session never opens staff.
Route::prefix('patient-portal')->name('portal.')->group(function () {
    Route::get('/login', [PortalAuthController::class, 'showLogin'])->name('login');
    Route::post('/otp/request', [PortalAuthController::class, 'requestOtp'])
        ->middleware('throttle:5,1')->name('otp.request');
    Route::get('/otp', [PortalAuthController::class, 'showOtp'])->name('otp');
    Route::post('/otp/verify', [PortalAuthController::class, 'verifyOtp'])
        ->middleware('throttle:10,1')->name('otp.verify');
    Route::post('/logout', [PortalAuthController::class, 'logout'])->name('logout');

    Route::middleware('portal.auth')->group(function () {
        Route::get('/', [PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/profile', [PortalController::class, 'profile'])->name('profile');
        Route::post('/profile/phone/request', [PortalController::class, 'requestPhoneOtp'])
            ->middleware('throttle:5,1')->name('profile.phone.request');
        Route::post('/profile/phone/verify', [PortalController::class, 'verifyPhoneOtp'])
            ->middleware('throttle:10,1')->name('profile.phone.verify');
        Route::get('/appointments', [PortalController::class, 'appointments'])->name('appointments');
        Route::get('/appointments/book', [PortalController::class, 'book'])->name('appointments.book');
        Route::get('/appointments/slots', [PortalController::class, 'slots'])->name('appointments.slots');
        Route::post('/appointments', [PortalController::class, 'storeAppointment'])->name('appointments.store');
        Route::post('/appointments/{appointment}/cancel', [PortalController::class, 'cancelAppointment'])->name('appointments.cancel');
        Route::get('/visits', [PortalController::class, 'visits'])->name('visits');
        Route::get('/prescriptions/{prescription}', [PortalController::class, 'prescription'])->name('prescription');
        Route::get('/prescriptions/{prescription}/pdf', [PortalController::class, 'prescriptionPdf'])->name('prescription.pdf');
        Route::get('/reports', [PortalController::class, 'reports'])->name('reports');
        Route::get('/reports/lab/{order}/pdf', [PortalController::class, 'labReportPdf'])->name('reports.lab.pdf');
        Route::get('/reports/radiology/{study}/pdf', [PortalController::class, 'radiologyReportPdf'])->name('reports.radiology.pdf');
        Route::get('/discharges', [PortalController::class, 'discharges'])->name('discharges');
        Route::get('/discharges/{admission}', [PortalController::class, 'discharge'])->name('discharge');
        Route::get('/discharges/{admission}/pdf', [PortalController::class, 'dischargePdf'])->name('discharge.pdf');
        Route::get('/bills', [PortalController::class, 'bills'])->name('bills');
        Route::get('/bills/{invoice}', [PortalController::class, 'bill'])->name('bill');
        Route::get('/receipts/{payment}', [PortalController::class, 'receipt'])->name('receipt');
        Route::get('/notifications', [PortalController::class, 'notifications'])->name('notifications');
    });
});

require __DIR__.'/auth.php';


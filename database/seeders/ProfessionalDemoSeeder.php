<?php

namespace Database\Seeders;

use App\Models\Admission;
use App\Models\Ambulance;
use App\Models\AmbulanceFuelLog;
use App\Models\AmbulanceTrip;
use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\Bed;
use App\Models\BillingDayClosing;
use App\Models\BillingInvoice;
use App\Models\BillingService as BillingServiceModel;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\DoctorAttendance;
use App\Models\DoctorLeave;
use App\Models\DoctorOrder;
use App\Models\DoctorSchedule;
use App\Models\EmergencyNote;
use App\Models\EmergencyVisit;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrPayroll;
use App\Models\HrShift;
use App\Models\InsuranceCompany;
use App\Models\IntakeOutputRecord;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvStore;
use App\Models\InvSupplier;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\LoginHistory;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\NotificationMessage;
use App\Models\NotificationPreference;
use App\Models\NursingNote;
use App\Models\NursingVital;
use App\Models\OpdVisit;
use App\Models\OperationTheatre;
use App\Models\Patient;
use App\Models\PatientPolicy;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\ProgressNote;
use App\Models\RadiologyInvestigation;
use App\Models\RadiologyStudy;
use App\Models\Setting;
use App\Models\ShiftHandover;
use App\Models\Surgery;
use App\Models\User;
use App\Models\Ward;
use App\Services\AccountsService;
use App\Services\AdmissionService;
use App\Services\AmbulanceService;
use App\Services\BillingService;
use App\Services\HrService;
use App\Services\InsuranceService;
use App\Services\InventoryService;
use App\Services\LabService;
use App\Services\NotificationService;
use App\Services\PayrollService;
use App\Services\PharmacyService;
use App\Services\RadiologyService;
use App\Services\SecurityAlertService;
use App\Services\SlotService;
use App\Services\SurgeryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Professional A-to-Z demo data (Phase: demo data entry).
 *
 * Runs AFTER DemoSeeder and expands its starter data into a full,
 * interconnected, realistic Pakistani hospital: 15 doctors, ~60 patients,
 * 30 days of appointments/OPD journeys, IPD + nursing, emergency,
 * pharmacy dispensing, lab/radiology in every workflow state, OT,
 * reconciled billing with baqaya aging, HR/payroll, inventory,
 * ambulance, insurance, patient portal, notifications and login history.
 *
 * Guarded exactly like DemoSeeder: only when SEED_DEMO_USERS=true and the
 * environment is not production. Idempotent: natural-key firstOrCreate
 * plus marker guards, so running it twice never duplicates or crashes.
 * All journeys go through the app's own services so DB guards, paisa
 * math and stock rules hold. Dates are relative to now() (Asia/Karachi)
 * so the data always looks current whenever it is seeded.
 */
class ProfessionalDemoSeeder extends Seeder
{
    private const MARK = 'PRO-DEMO';

    /** @var array<string, ?User> */
    private array $users = [];

    /** @var array<string, Doctor> doctor name => model */
    private array $doctors = [];

    /** @var array<string, Medicine> generic name => model */
    private array $medicines = [];

    /** @var array<string, LabTest> code => model */
    private array $labTests = [];

    /** @var array<string, RadiologyInvestigation> code => model */
    private array $investigations = [];

    public function run(): void
    {
        if (app()->environment('production') || ! filter_var(env('SEED_DEMO_USERS', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $this->seedSettings();
        $this->seedDoctors();
        $this->seedPatients();
        $this->seedPharmacyCatalog();
        $this->seedLabCatalog();
        $this->seedRadiologyCatalog();
        $this->seedWardsAndBeds();
        $this->seedAppointmentsAndOpd();
        $this->seedDispensing();
        $this->seedAdmissions();
        $this->seedNursing();
        $this->seedEmergency();
        $this->seedLabOrders();
        $this->seedRadiologyStudies();
        $this->seedSurgeries();
        $this->seedBilling();
        $this->seedInsurance();
        $this->seedAmbulance();
        $this->seedHrAndPayroll();
        $this->seedInventory();
        $this->seedAccounts();
        $this->seedPortalExtras();
        $this->seedNotifications();
        $this->seedLoginHistory();

        Auth::logout();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function user(string $email): ?User
    {
        return $this->users[$email] ??= User::where('email', $email)->first();
    }

    private function receptionist(): ?User
    {
        return $this->user('receptionist@hospital.local');
    }

    private function cashier(): ?User
    {
        return $this->user('cashier@hospital.local');
    }

    private function admin(): ?User
    {
        return $this->user('hospital-administrator@hospital.local')
            ?? User::role('Super Admin')->first();
    }

    /** Move a record's timestamps without firing events. */
    private function backdate(Model $model, Carbon $at): void
    {
        $model->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
    }

    private function doctorByName(string $name): ?Doctor
    {
        return $this->doctors[$name] ??= Doctor::where('name', $name)->first();
    }

    /** Deterministic pick from a list by index. */
    private function pick(array $items, int $i): mixed
    {
        return $items[$i % count($items)];
    }

    // ------------------------------------------------------------------
    // 1. Settings — complete the demo branding, never overwrite user edits
    // ------------------------------------------------------------------

    private function seedSettings(): void
    {
        $defaults = Setting::defaults();
        $completed = [
            'address' => '12-B Main Boulevard, Gulberg III, Lahore, Punjab, Pakistan',
            'invoice_footer' => 'Thank you for choosing City Care Hospital. For billing queries call 042-3577 0000. Get well soon.',
            'about_text' => 'City Care Hospital, Gulberg Lahore, provides round-the-clock emergency care, specialist consultations, modern diagnostics, surgery and compassionate inpatient services for the whole family.',
        ];
        foreach ($completed as $key => $value) {
            // Only fill while the setting still holds its factory default,
            // so a hospital that already typed its own details keeps them.
            if (Setting::get($key) === ($defaults[$key] ?? null)) {
                Setting::set($key, $value);
            }
        }
    }

    // ------------------------------------------------------------------
    // 2. Doctors — 15 across departments, schedules, leave, attendance
    // ------------------------------------------------------------------

    private function seedDoctors(): void
    {
        $departments = Department::pluck('id', 'slug');
        $newDoctors = [
            ['Dr. Salman Khalid', 'Consultant Neurologist', 'neurology', 'MBBS, FCPS (Neurology)', 3000, 13, true],
            ['Dr. Nadia Aslam', 'Consultant Surgeon', 'surgery', 'MBBS, FCPS (General Surgery)', 2800, 12, true],
            ['Dr. Zainab Raza', 'Consultant Gynecologist', 'gynecology', 'MBBS, FCPS (Gynecology & Obstetrics)', 2500, 10, false],
            ['Dr. Imran Sheikh', 'ENT Specialist', 'ent', 'MBBS, FCPS (ENT)', 2000, 9, false],
            ['Dr. Rabia Anwar', 'Consultant Ophthalmologist', 'ophthalmology', 'MBBS, FCPS (Ophthalmology)', 2200, 10, false],
            ['Dr. Faisal Mahmood', 'Consultant Gastroenterologist', 'gastroenterology', 'MBBS, FCPS (Gastroenterology)', 3000, 14, true],
            ['Dr. Sana Iqbal', 'Dental Surgeon', 'dentistry', 'BDS, MDS (Operative Dentistry)', 1500, 7, false],
            ['Dr. Kamran Akhtar', 'Emergency Physician', 'emergency', 'MBBS, FCPS (Emergency Medicine)', 2500, 11, false],
            ['Dr. Mahnoor Fatima', 'Consultant Radiologist', 'radiology', 'MBBS, FCPS (Diagnostic Radiology)', 2500, 10, false],
        ];

        foreach ($newDoctors as [$name, $spec, $dept, $qual, $fee, $exp, $featured]) {
            $doctor = Doctor::updateOrCreate(
                ['name' => $name],
                [
                    'specialization' => $spec,
                    'department_id' => $departments[$dept] ?? null,
                    'qualifications' => $qual,
                    'consultation_fee' => $fee,
                    'experience_years' => $exp,
                    'bio' => "{$name} is a senior specialist at City Care Hospital, known for careful diagnosis and clear, honest guidance to patients and families.",
                    'is_featured' => $featured,
                    'is_available' => true,
                    'is_active' => true,
                ]
            );
            $this->doctors[$name] = $doctor;
        }

        foreach (Doctor::all() as $doctor) {
            $this->doctors[$doctor->name] = $doctor;
        }

        // Schedules: Mon–Sat mornings for everyone; evenings for a few.
        $eveningDoctors = ['Dr. Ahmed Raza', 'Dr. Bilal Hussain', 'Dr. Nadia Aslam', 'Dr. Faisal Mahmood', 'Dr. Fatima Khan'];
        foreach (Doctor::all() as $doctor) {
            foreach ([1, 2, 3, 4, 5, 6] as $day) {
                DoctorSchedule::firstOrCreate(
                    ['doctor_id' => $doctor->id, 'day_of_week' => $day, 'start_time' => '09:00'],
                    ['end_time' => '13:00', 'slot_duration_minutes' => 15, 'is_active' => true]
                );
            }
            if (in_array($doctor->name, $eveningDoctors, true)) {
                foreach ([1, 3, 5] as $day) {
                    DoctorSchedule::firstOrCreate(
                        ['doctor_id' => $doctor->id, 'day_of_week' => $day, 'start_time' => '17:00'],
                        ['end_time' => '20:00', 'slot_duration_minutes' => 20, 'is_active' => true]
                    );
                }
            }
        }

        // Leave: one doctor currently on leave, one going next week.
        $admin = $this->admin();
        if ($imran = $this->doctorByName('Dr. Imran Sheikh')) {
            DoctorLeave::firstOrCreate(
                ['doctor_id' => $imran->id, 'from_date' => now()->subDay()->toDateString()],
                ['to_date' => now()->addDay()->toDateString(), 'reason' => 'Family commitment (demo)', 'status' => 'approved', 'approved_by' => $admin?->id]
            );
        }
        if ($nadia = $this->doctorByName('Dr. Nadia Aslam')) {
            DoctorLeave::firstOrCreate(
                ['doctor_id' => $nadia->id, 'from_date' => now()->addDays(5)->toDateString()],
                ['to_date' => now()->addDays(8)->toDateString(), 'reason' => 'Conference — surgical update course (demo)', 'status' => 'approved', 'approved_by' => $admin?->id]
            );
        }

        // Attendance: today + the past week (reports / availability KPIs).
        foreach (Doctor::all() as $index => $doctor) {
            for ($d = 0; $d <= 7; $d++) {
                $date = now()->subDays($d);
                $status = 'present';
                if ($doctor->isOnApprovedLeave($date)) {
                    $status = 'leave';
                } elseif (($index + $d) % 11 === 0) {
                    $status = 'absent';
                } elseif (($index + $d) % 7 === 0) {
                    $status = 'late';
                }
                $existing = DoctorAttendance::where('doctor_id', $doctor->id)
                    ->whereDate('date', $date->toDateString())
                    ->first();
                if ($existing) {
                    $existing->update(['status' => $status, 'check_in' => $status === 'late' ? '09:25' : '08:55', 'check_out' => $d > 0 ? '13:05' : null]);
                } else {
                    DoctorAttendance::create([
                        'doctor_id' => $doctor->id,
                        'date' => $date->toDateString(),
                        'status' => $status,
                        'check_in' => $status === 'late' ? '09:25' : '08:55',
                        'check_out' => $d > 0 ? '13:05' : null,
                    ]);
                }
            }
        }

        // Doctor commission percentages (payroll demo).
        foreach (['Dr. Fatima Khan' => 15, 'Dr. Bilal Hussain' => 10, 'Dr. Nadia Aslam' => 15] as $name => $percent) {
            $this->doctorByName($name)?->update(['commission_percent' => $percent]);
        }
    }

    // ------------------------------------------------------------------
    // 3. Patients — ~48 more (total ≈ 60 with DemoSeeder's 12)
    // ------------------------------------------------------------------

    private function seedPatients(): void
    {
        $maleFirst = ['Muhammad', 'Ali', 'Ahmed', 'Usman', 'Bilal', 'Hamza', 'Hassan', 'Omar', 'Ibrahim', 'Yusuf', 'Talha', 'Saad', 'Danish', 'Shahzaib', 'Arslan', 'Waqas', 'Noman', 'Fahad', 'Adnan', 'Rizwan'];
        $femaleFirst = ['Fatima', 'Ayesha', 'Maryam', 'Zainab', 'Hira', 'Noor', 'Amna', 'Iqra', 'Mahnoor', 'Sana', 'Rabia', 'Khadija', 'Areeba', 'Hafsa', 'Anaya', 'Mehwish', 'Shazia', 'Nimra', 'Laiba', 'Eman'];
        $surnames = ['Khan', 'Ahmed', 'Malik', 'Raza', 'Hussain', 'Shah', 'Iqbal', 'Aslam', 'Tariq', 'Sheikh', 'Butt', 'Chaudhry', 'Awan', 'Qureshi', 'Siddiqui', 'Farooq', 'Aziz', 'Akhtar', 'Mahmood', 'Anwar'];
        $blood = ['B+', 'O+', 'A+', 'O+', 'B+', 'A-', 'O-', 'AB+', 'B-', 'A+'];
        $areas = ['Model Town', 'Johar Town', 'DHA Phase 5', 'Gulberg III', 'Wapda Town', 'Cantt', 'Iqbal Town', 'Valencia Town', 'Bahria Town', 'Faisal Town'];
        $allergies = [null, null, null, 'Penicillin', null, 'Dust', null, 'Sulfa drugs', null, 'Peanuts', null, 'NSAIDs', null, 'Latex'];
        $conditions = [null, 'Hypertension', null, 'Diabetes Type 2', null, 'Asthma', null, 'Hypothyroidism', null, 'Hypertension, Diabetes', null, 'Migraine', null, 'GERD'];
        $relations = ['Father', 'Mother', 'Brother', 'Wife', 'Husband', 'Son', 'Daughter'];

        for ($i = 0; $i < 48; $i++) {
            $female = $i % 2 === 1;
            $name = $this->pick($female ? $femaleFirst : $maleFirst, $i * 3 + 1).' '.$this->pick($surnames, $i * 7 + 2);
            $cnic = sprintf('35202-%07d-%d', 4000000 + $i * 211, ($i * 3) % 10);
            $age = 3 + (($i * 13) % 74);
            $phone = sprintf('03%02d-%07d', 10 + ($i % 35), 2000000 + (($i * 1379) % 7000000));

            $patient = Patient::firstOrCreate(
                ['cnic' => $cnic],
                [
                    'full_name' => $name,
                    'gender' => $female ? 'female' : 'male',
                    'date_of_birth' => now()->subYears($age)->subDays(($i * 29) % 300)->toDateString(),
                    'blood_group' => $this->pick($blood, $i),
                    'phone' => $phone,
                    'email' => Str::slug($name, '.').$i.'@example.com',
                    'address' => 'House '.(5 + $i).', Street '.(1 + ($i % 18)).', '.$this->pick($areas, $i).', Lahore, Pakistan',
                    'emergency_contact_name' => $this->pick($maleFirst, $i + 4).' '.$this->pick($surnames, $i),
                    'emergency_contact_phone' => sprintf('03%02d-%07d', 21 + ($i % 20), 3000000 + (($i * 997) % 6000000)),
                    'emergency_contact_relation' => $this->pick($relations, $i),
                    'allergies' => $this->pick($allergies, $i),
                    'existing_diseases' => $this->pick($conditions, $i),
                    'medical_history' => $i % 9 === 0 ? 'Appendectomy in 2019. No other major illness.' : null,
                    'status' => 'active',
                ]
            );

            // Spread registrations over the last 60 days for trend charts.
            if ($patient->wasRecentlyCreated) {
                $this->backdate($patient, now()->subDays(($i * 5) % 60)->setTime(9 + ($i % 8), ($i * 7) % 60));
            }
        }
    }

    // ------------------------------------------------------------------
    // 4. Pharmacy catalog — 25 more medicines with FEFO batch variety
    // ------------------------------------------------------------------

    private function seedPharmacyCatalog(): void
    {
        // name, generic, form, strength, unit, category, sale Rs, reorder, allergy group
        $defs = [
            ['Augmentin', 'Co-amoxiclav', 'Tablet', '625mg', 'tablet', 'Antibiotic', 68, 60, 'penicillin'],
            ['Flagyl', 'Metronidazole', 'Tablet', '400mg', 'tablet', 'Antibiotic', 12, 80, null],
            ['Brufen', 'Ibuprofen', 'Tablet', '400mg', 'tablet', 'NSAID', 14, 100, 'nsaid'],
            ['Calpol', 'Paracetamol', 'Syrup', '120ml', 'bottle', 'Analgesic', 180, 30, null],
            ['Arinac', 'Ibuprofen + Pseudoephedrine', 'Tablet', '200mg', 'tablet', 'Cold & Flu', 16, 60, 'nsaid'],
            ['Risek', 'Omeprazole', 'Capsule', '20mg', 'capsule', 'Antacid', 28, 80, null],
            ['Losar', 'Losartan', 'Tablet', '50mg', 'tablet', 'Antihypertensive', 22, 80, null],
            ['Glucophage', 'Metformin', 'Tablet', '500mg', 'tablet', 'Antidiabetic', 9, 120, null],
            ['Ventolin', 'Salbutamol', 'Inhaler', '100mcg', 'inhaler', 'Bronchodilator', 420, 15, null],
            ['Deltacortril', 'Prednisolone', 'Tablet', '5mg', 'tablet', 'Steroid', 7, 60, null],
            ['Zyrtec', 'Cetirizine', 'Tablet', '10mg', 'tablet', 'Antihistamine', 11, 80, null],
            ['Motilium', 'Domperidone', 'Tablet', '10mg', 'tablet', 'Antiemetic', 13, 60, null],
            ['Gravinate', 'Dimenhydrinate', 'Tablet', '50mg', 'tablet', 'Antiemetic', 8, 60, null],
            ['Lasix', 'Furosemide', 'Tablet', '40mg', 'tablet', 'Diuretic', 10, 60, null],
            ['Cardace', 'Ramipril', 'Tablet', '5mg', 'tablet', 'Antihypertensive', 18, 60, null],
            ['Inj. Diclofenac', 'Diclofenac Sodium', 'Injection', '75mg/3ml', 'ampoule', 'NSAID', 95, 40, 'nsaid'],
            ['Inj. Ondansetron', 'Ondansetron', 'Injection', '4mg/2ml', 'ampoule', 'Antiemetic', 140, 30, null],
            ['NS 0.9% 1000ml', 'Normal Saline', 'Infusion', '1000ml', 'bottle', 'IV Fluid', 220, 50, null],
            ['Dextrose 5% 1000ml', 'Dextrose', 'Infusion', '1000ml', 'bottle', 'IV Fluid', 230, 50, null],
            ['Surbex-Z', 'Multivitamin', 'Tablet', '—', 'tablet', 'Vitamin', 25, 60, null],
            ['Fefol', 'Ferrous Sulphate + Folic Acid', 'Capsule', '150mg', 'capsule', 'Haematinic', 15, 60, null],
            ['Caflam', 'Diclofenac Potassium', 'Tablet', '50mg', 'tablet', 'NSAID', 17, 60, 'nsaid'],
            ['Xanax', 'Alprazolam', 'Tablet', '0.25mg', 'tablet', 'Anxiolytic', 20, 30, null],
            ['Inj. Insulin Regular', 'Insulin Regular', 'Injection', '100 units/ml', 'vial', 'Antidiabetic', 380, 20, null],
            ['Betnovate', 'Betamethasone', 'Cream', '15g', 'tube', 'Topical Steroid', 160, 25, null],
        ];

        foreach ($defs as $i => [$name, $generic, $form, $strength, $unit, $category, $price, $reorder, $group]) {
            $medicine = Medicine::firstOrCreate(
                ['name' => $name, 'generic_name' => $generic],
                [
                    'form' => $form, 'strength' => $strength, 'unit' => $unit, 'category' => $category,
                    'sale_price_paisa' => $price * 100, 'reorder_level' => $reorder,
                    'allergy_group' => $group, 'is_active' => true,
                ]
            );
            $this->medicines[$generic] = $medicine;

            // Two batches per medicine: one sooner-expiring (FEFO), one fresh.
            // A few deliberately near-expiry / low-stock / one expired.
            $nearExpiry = in_array($generic, ['Cetirizine', 'Furosemide'], true);
            $expired = $generic === 'Dimenhydrinate';
            $lowStock = in_array($generic, ['Salbutamol', 'Insulin Regular'], true);
            $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $generic), 0, 3));

            MedicineBatch::firstOrCreate(
                ['medicine_id' => $medicine->id, 'batch_number' => $prefix.'-'.(300 + $i)],
                [
                    'expiry_date' => now()->addDays($expired ? -12 : ($nearExpiry ? 18 : 90 + ($i * 7) % 120))->toDateString(),
                    'quantity' => $lowStock ? 6 : 120 + ($i * 13) % 200,
                    'initial_quantity' => $lowStock ? 6 : 120 + ($i * 13) % 200,
                    'purchase_price_paisa' => (int) round($price * 55),
                    'supplier' => $this->pick(['ABC Pharma', 'MediSupply', 'ColdChain Ltd', 'PharmaDist PK'], $i),
                    'received_at' => now()->subDays(15 + ($i % 20))->toDateString(),
                    'status' => 'active',
                ]
            );
            MedicineBatch::firstOrCreate(
                ['medicine_id' => $medicine->id, 'batch_number' => $prefix.'-'.(500 + $i)],
                [
                    'expiry_date' => now()->addDays(300 + ($i * 11) % 200)->toDateString(),
                    'quantity' => 300 + ($i * 17) % 400,
                    'initial_quantity' => 300 + ($i * 17) % 400,
                    'purchase_price_paisa' => (int) round($price * 55),
                    'supplier' => $this->pick(['ABC Pharma', 'MediSupply'], $i + 1),
                    'received_at' => now()->subDays(5)->toDateString(),
                    'status' => 'active',
                ]
            );
        }

        // Fresh Amoxicillin batch so the allergy-override demo can dispense
        // (DemoSeeder's only Amoxicillin batch is expired on purpose).
        $amoxicillin = Medicine::where('generic_name', 'Amoxicillin')->first();
        if ($amoxicillin) {
            $this->medicines['Amoxicillin'] = $amoxicillin;
            MedicineBatch::firstOrCreate(
                ['medicine_id' => $amoxicillin->id, 'batch_number' => 'AMX-240'],
                [
                    'expiry_date' => now()->addDays(210)->toDateString(),
                    'quantity' => 200, 'initial_quantity' => 200,
                    'purchase_price_paisa' => 1200, 'supplier' => 'MediSupply',
                    'received_at' => now()->subDays(3)->toDateString(), 'status' => 'active',
                ]
            );
        }
        foreach (Medicine::all() as $medicine) {
            $this->medicines[$medicine->generic_name] ??= $medicine;
        }
    }

    // ------------------------------------------------------------------
    // 5. Lab catalog additions
    // ------------------------------------------------------------------

    private function seedLabCatalog(): void
    {
        // name, code, category, sample, price Rs, turnaround h, params [name, unit, min, max, gender, critLow, critHigh]
        $defs = [
            ['Urine Routine Examination', 'URE', 'Clinical Pathology', 'Urine', 500, 3, [
                ['Pus Cells', '/HPF', 0, 5, 'any', null, null],
                ['RBCs', '/HPF', 0, 2, 'any', null, null],
                ['Protein', 'mg/dL', 0, 30, 'any', null, null],
            ]],
            ['HbA1c', 'HBA1C', 'Biochemistry', 'Blood', 1500, 8, [
                ['HbA1c', '%', 4.0, 5.6, 'any', null, 12.0],
            ]],
            ['Serum Electrolytes', 'ELECT', 'Biochemistry', 'Blood', 1400, 4, [
                ['Sodium', 'mmol/L', 136, 145, 'any', 120, 160],
                ['Potassium', 'mmol/L', 3.5, 5.1, 'any', 2.8, 6.5],
                ['Chloride', 'mmol/L', 98, 107, 'any', null, null],
            ]],
            ['Urea & Creatinine', 'RFT', 'Biochemistry', 'Blood', 1100, 4, [
                ['Urea', 'mg/dL', 15, 40, 'any', null, 200],
                ['Creatinine', 'mg/dL', 0.6, 1.3, 'any', null, 10.0],
            ]],
            ['Dengue NS1 Antigen', 'DENGUE', 'Serology', 'Blood', 2200, 6, [
                ['NS1 Antigen Index', 'index', 0, 0.9, 'any', null, null],
            ]],
            ['Typhidot IgM', 'TYPHI', 'Serology', 'Blood', 1600, 6, [
                ['Typhidot IgM Index', 'index', 0, 0.9, 'any', null, null],
            ]],
            ['Blood Group & Rh', 'BGROUP', 'Haematology', 'Blood', 600, 2, [
                ['ABO Group Code', 'code', 1, 4, 'any', null, null],
            ]],
            ['PT / INR', 'PTINR', 'Haematology', 'Blood', 1300, 4, [
                ['Prothrombin Time', 'sec', 11, 13.5, 'any', null, 40],
                ['INR', 'ratio', 0.9, 1.2, 'any', null, 5.0],
            ]],
            ['Hepatitis B Surface Antigen', 'HBSAG', 'Serology', 'Blood', 1800, 8, [
                ['HBsAg Index', 'index', 0, 0.9, 'any', null, null],
            ]],
            ['Anti-HCV', 'HCV', 'Serology', 'Blood', 1800, 8, [
                ['Anti-HCV Index', 'index', 0, 0.9, 'any', null, null],
            ]],
        ];

        foreach ($defs as [$name, $code, $category, $sample, $price, $turnaround, $params]) {
            $test = LabTest::firstOrCreate(['code' => $code], [
                'name' => $name, 'category' => $category, 'sample_type' => $sample,
                'price_paisa' => $price * 100, 'turnaround_hours' => $turnaround, 'is_active' => true,
            ]);
            $this->labTests[$code] = $test;
            if ($test->parameters()->count() === 0) {
                foreach ($params as $i => [$pname, $unit, $min, $max, $gender, $critLow, $critHigh]) {
                    $parameter = $test->parameters()->create([
                        'name' => $pname, 'unit' => $unit, 'is_numeric' => true,
                        'critical_low' => $critLow, 'critical_high' => $critHigh, 'sort_order' => $i,
                    ]);
                    $parameter->ranges()->create(['gender' => $gender, 'min_value' => $min, 'max_value' => $max, 'unit' => $unit]);
                }
            }
        }
        foreach (LabTest::all() as $test) {
            $this->labTests[$test->code] ??= $test;
        }
    }

    // ------------------------------------------------------------------
    // 6. Radiology catalog additions
    // ------------------------------------------------------------------

    private function seedRadiologyCatalog(): void
    {
        $defs = [
            ['Ultrasound Obstetric', 'US-OBS', 'ultrasound', 3000, 'US-1', 30, 'Full bladder required in early pregnancy. Bring previous reports.'],
            ['X-Ray Abdomen Erect', 'XR-ABD', 'xray', 1400, 'X-Ray 1', 15, null],
            ['X-Ray Lumbar Spine', 'XR-LS', 'xray', 1600, 'X-Ray 1', 15, null],
            ['MRI Knee', 'MRI-KNEE', 'mri', 16000, 'MRI Room', 45, 'Remove all metal objects. Inform staff about any implant.'],
            ['CT Chest', 'CT-CHEST', 'ct', 14000, 'CT Room', 30, 'Remove metal objects. Inform staff about contrast allergy.'],
            ['Mammography', 'MAMMO', 'xray', 4500, 'X-Ray 2', 20, 'Do not apply deodorant or talcum powder on the day.'],
        ];
        foreach ($defs as [$name, $code, $modality, $price, $room, $minutes, $prep]) {
            $this->investigations[$code] = RadiologyInvestigation::firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'modality' => $modality, 'price_paisa' => $price * 100, 'default_room' => $room, 'duration_minutes' => $minutes, 'preparation_instructions' => $prep, 'is_active' => true]
            );
        }
        foreach (RadiologyInvestigation::all() as $inv) {
            $this->investigations[$inv->code] ??= $inv;
        }
    }

    // ------------------------------------------------------------------
    // 7. Wards & beds — add Maternity, Emergency Ward, HDU + bed states
    // ------------------------------------------------------------------

    private function seedWardsAndBeds(): void
    {
        $newWards = [
            ['Maternity Ward', 'other', '2nd Floor', 4500, 8, 'general'],
            ['Emergency Ward', 'emergency', 'Ground Floor', 5000, 6, 'general'],
            ['HDU', 'hdu', 'Ground Floor', 9000, 4, 'icu'],
        ];
        foreach ($newWards as [$name, $type, $floor, $charge, $bedCount, $bedType]) {
            $ward = Ward::firstOrCreate(['name' => $name], [
                'type' => $type, 'floor' => $floor, 'daily_charge' => $charge, 'is_active' => true,
                'description' => $name.' — City Care Hospital',
            ]);
            for ($i = 1; $i <= $bedCount; $i++) {
                Bed::firstOrCreate(
                    ['ward_id' => $ward->id, 'bed_number' => str_pad((string) $i, 2, '0', STR_PAD_LEFT)],
                    ['bed_type' => $bedType, 'status' => 'available', 'is_active' => true]
                );
            }
        }

        // Bed-state variety on the bed board (only touch beds still free).
        $statePlan = [
            ['Medical Ward A', '11', 'reserved', 'Reserved for elective admission tomorrow'],
            ['Surgical Ward B', '10', 'maintenance', 'Bed motor under repair'],
            ['ICU', '06', 'maintenance', 'Ventilator servicing'],
            ['Private Rooms', '06', 'reserved', 'Booked by family — advance received'],
            ['Paeds Ward', '08', 'cleaning', 'Deep cleaning after discharge'],
        ];
        foreach ($statePlan as [$wardName, $bedNo, $status, $note]) {
            $bed = Bed::whereHas('ward', fn ($q) => $q->where('name', $wardName))
                ->where('bed_number', $bedNo)->first();
            if ($bed && $bed->status === 'available') {
                $bed->update(['status' => $status, 'notes' => $note]);
            }
        }
    }

    // ------------------------------------------------------------------
    // 8. Appointments + OPD journeys (past 30 days, today, next week)
    // ------------------------------------------------------------------

    /** Complaint bank by department slug: [complaint, diagnosis, [[generic, display, dose, freq, days, instructions, qty]...], lab code|null, radiology code|null] */
    private function complaintBank(): array
    {
        return [
            'cardiology' => [
                ['Chest discomfort on exertion', 'Stable angina — for cardiac workup', [['Aspirin', 'Aspirin 75mg', '1 tablet', '1+0+0', 30, 'After breakfast', 30], ['Atorvastatin', 'Atorvastatin 20mg', '1 tablet', '0+0+1', 30, 'At bedtime', 30], ['Metoprolol', 'Metoprolol 50mg', '1 tablet', '1+0+1', 30, 'After food', 60]], 'LIPID', 'ECG'],
                ['Palpitations and breathlessness', 'Palpitations — ECG advised', [['Metoprolol', 'Metoprolol 50mg', '1 tablet', '1+0+0', 14, 'Morning', 14]], null, 'ECG'],
                ['High blood pressure follow-up', 'Essential hypertension — controlled', [['Losartan', 'Losartan 50mg', '1 tablet', '1+0+0', 30, 'Morning', 30], ['Ramipril', 'Ramipril 5mg', '1 tablet', '0+0+1', 30, 'At bedtime', 30]], 'RFT', null],
            ],
            'general-medicine' => [
                ['Fever and body aches for 3 days', 'Viral fever', [['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+1+1', 3, 'After food', 9], ['Cetirizine', 'Cetirizine 10mg', '1 tablet', '0+0+1', 5, 'At bedtime', 5]], 'CBC', null],
                ['Persistent cough', 'Acute bronchitis', [['Dextromethorphan', 'Cough Relief Syrup', '2 tsp', '1+1+1', 5, 'After food', 1], ['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+0+1', 3, 'After food', 6]], null, 'XR-CHEST'],
                ['Weakness and dizziness', 'Anaemia — iron deficiency', [['Ferrous Sulphate + Folic Acid', 'Fefol', '1 capsule', '1+0+0', 30, 'Before breakfast', 30], ['Multivitamin', 'Surbex-Z', '1 tablet', '1+0+0', 30, 'After breakfast', 30]], 'CBC', null],
                ['Loose motions since yesterday', 'Acute gastroenteritis', [['Oral Rehydration Salts', 'ORS', '1 sachet in 1L water', '1+1+1', 2, 'Sip frequently', 3], ['Metronidazole', 'Metronidazole 400mg', '1 tablet', '1+1+1', 5, 'After food', 15]], null, null],
            ],
            'orthopedics' => [
                ['Knee pain while walking', 'Osteoarthritis — knee', [['Ibuprofen', 'Ibuprofen 400mg', '1 tablet', '1+0+1', 7, 'After food', 14], ['Diclofenac Potassium', 'Caflam 50mg', '1 tablet', '0+0+1', 5, 'After dinner', 5]], null, 'XR-KNEE'],
                ['Lower back pain', 'Mechanical back pain', [['Diclofenac Potassium', 'Caflam 50mg', '1 tablet', '1+0+1', 5, 'After food', 10], ['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+1+1', 3, 'After food', 9]], null, 'XR-LS'],
            ],
            'gynecology' => [
                ['Antenatal checkup — 24 weeks', 'Antenatal care — progressing well', [['Ferrous Sulphate + Folic Acid', 'Fefol', '1 capsule', '1+0+0', 30, 'Morning', 30]], 'CBC', 'US-OBS'],
                ['Irregular periods', 'Irregular menstrual cycle — under evaluation', [['Multivitamin', 'Surbex-Z', '1 tablet', '1+0+0', 30, 'After breakfast', 30]], null, 'US-PELVIS'],
            ],
            'pediatrics' => [
                ['Fever and cough in child', 'Upper respiratory infection', [['Paracetamol', 'Calpol Syrup', '1 tsp', '1+1+1', 3, 'After food', 1]], null, null],
                ['Loose motions in child', 'Mild dehydration — ORS advised', [['Oral Rehydration Salts', 'ORS', 'Small sips', '1+1+1', 2, 'After each stool', 2]], null, null],
            ],
            'dermatology' => [
                ['Itchy skin rash', 'Allergic dermatitis', [['Cetirizine', 'Cetirizine 10mg', '1 tablet', '0+0+1', 7, 'At bedtime', 7], ['Betamethasone', 'Betnovate Cream', 'Apply thin layer', '1+0+1', 7, 'On affected area', 1]], null, null],
                ['Acne on face', 'Acne vulgaris', [['Cetirizine', 'Cetirizine 10mg', '1 tablet', '0+0+1', 14, 'At bedtime', 14]], null, null],
            ],
            'ent' => [
                ['Ear pain and reduced hearing', 'Otitis media', [['Co-amoxiclav', 'Augmentin 625mg', '1 tablet', '1+0+1', 7, 'After food', 14], ['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+1+1', 3, 'After food', 9]], null, null],
                ['Sore throat and fever', 'Acute tonsillitis', [['Amoxicillin', 'Amoxicillin 250mg', '1 capsule', '1+1+1', 5, 'After food', 15]], null, null],
            ],
            'ophthalmology' => [
                ['Red, watery eye', 'Allergic conjunctivitis', [['Cetirizine', 'Cetirizine 10mg', '1 tablet', '0+0+1', 5, 'At bedtime', 5]], null, null],
                ['Blurred vision — glasses check', 'Refractive error — glasses prescribed', [['Multivitamin', 'Surbex-Z', '1 tablet', '1+0+0', 30, 'After breakfast', 30]], null, null],
            ],
            'gastroenterology' => [
                ['Acidity and heartburn', 'GERD', [['Omeprazole', 'Omeprazole 20mg', '1 capsule', '1+0+0', 14, 'Before breakfast', 14], ['Domperidone', 'Domperidone 10mg', '1 tablet', '1+0+1', 7, 'Before food', 14]], null, null],
                ['Right upper abdominal pain', '? Gallstones — ultrasound advised', [['Diclofenac Potassium', 'Caflam 50mg', '1 tablet', '1+0+1', 3, 'After food', 6]], 'LFT', 'US-ABD'],
            ],
            'neurology' => [
                ['Recurrent headaches', 'Migraine', [['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+0+1', 5, 'When needed', 10], ['Domperidone', 'Domperidone 10mg', '1 tablet', '1+0+0', 5, 'Morning', 5]], null, 'MRI-BRAIN'],
                ['Dizziness and imbalance', 'Vertigo — under evaluation', [['Dimenhydrinate', 'Gravinate 50mg', '1 tablet', '1+0+1', 5, 'After food', 10]], null, null],
            ],
            'dentistry' => [
                ['Toothache — lower molar', 'Dental caries — filling advised', [['Ibuprofen', 'Ibuprofen 400mg', '1 tablet', '1+0+1', 3, 'After food', 6]], null, null],
            ],
            'surgery' => [
                ['Hernia review', 'Inguinal hernia — surgery advised', [['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+0+1', 3, 'After food', 6]], null, 'US-ABD'],
                ['Wound review after surgery', 'Post-op wound healing well', [['Co-amoxiclav', 'Augmentin 625mg', '1 tablet', '1+0+1', 5, 'After food', 10]], null, null],
            ],
            'emergency' => [
                ['Minor injury — dressing review', 'Soft tissue injury — recovering', [['Paracetamol', 'Paracetamol 500mg', '1 tablet', '1+0+1', 3, 'After food', 6]], null, null],
            ],
        ];
    }

    /**
     * Idempotent appointment lookup. SQLite stores cast dates as
     * 'Y-m-d 00:00:00' text and times as 'H:i:s', so a plain firstOrCreate
     * on ('date' => 'Y-m-d', 'slot_start' => 'H:i') misses existing rows
     * and duplicates them on re-run. Match with whereDate + time prefix.
     */
    private function appointmentFor(Doctor $doctor, Carbon $date, string $slotStart, Patient $patient, array $values): Appointment
    {
        $existing = Appointment::where('doctor_id', $doctor->id)
            ->whereDate('date', $date->toDateString())
            ->where('slot_start', 'like', $slotStart.'%')
            ->where('patient_id', $patient->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        return Appointment::create(array_merge([
            'doctor_id' => $doctor->id,
            'date' => $date->toDateString(),
            'slot_start' => $slotStart,
            'patient_id' => $patient->id,
        ], $values));
    }

    private function seedAppointmentsAndOpd(): void
    {
        if (! Schema::hasTable('appointments')) {
            return;
        }
        $reception = $this->receptionist();
        $patients = Patient::orderBy('id')->get();
        if ($patients->isEmpty()) {
            return;
        }
        $bank = $this->complaintBank();
        $slotService = app(SlotService::class);
        $coreDoctors = Doctor::orderBy('id')->get()
            ->filter(fn (Doctor $d) => isset($bank[$d->department?->slug ?? '']))
            ->values();

        $patientCursor = 0;
        $nextPatient = function () use ($patients, &$patientCursor) {
            $patient = $patients[$patientCursor % $patients->count()];
            $patientCursor++;

            return $patient;
        };

        // ---- Past 30 days: completed journeys + cancelled / no-show mix ----
        foreach ($coreDoctors as $dIndex => $doctor) {
            $slug = $doctor->department->slug;
            for ($daysAgo = 30; $daysAgo >= 1; $daysAgo--) {
                $date = now()->subDays($daysAgo);
                if ($date->isSunday() || $doctor->isOnApprovedLeave($date)) {
                    continue;
                }
                // Denser in the last two weeks, lighter before that.
                $perDay = $daysAgo <= 14 ? 2 + (($dIndex + $daysAgo) % 2) : (($dIndex + $daysAgo) % 3 === 0 ? 2 : 0);
                $slotStarts = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30'];
                for ($s = 0; $s < $perDay; $s++) {
                    $slotStart = $slotStarts[($dIndex + $daysAgo + $s) % count($slotStarts)];
                    $patient = $nextPatient();
                    $roll = ($dIndex * 7 + $daysAgo * 3 + $s) % 13;
                    $status = $roll === 5 ? 'cancelled' : ($roll === 9 ? 'no_show' : 'completed');

                    $appointment = $this->appointmentFor($doctor, $date, $slotStart, $patient, [
                            'department_id' => $doctor->department_id,
                            'slot_end' => Carbon::parse($slotStart)->addMinutes(15)->format('H:i'),
                            'type' => $s === 0 && $daysAgo % 4 === 0 ? 'follow_up' : 'consultation',
                            'fee' => $doctor->consultation_fee,
                            'status' => $status,
                            'notes' => self::MARK.' historical booking',
                            'cancelled_reason' => $status === 'cancelled' ? 'Patient requested another day' : null,
                            'created_by' => $reception?->id,
                        ]);
                    if ($appointment->wasRecentlyCreated) {
                        $this->backdate($appointment, $date->copy()->subDay()->setTime(16, 30));
                    }

                    if ($status === 'completed') {
                        $this->completeOpdJourney($appointment, $bank[$slug], $dIndex + $daysAgo + $s);
                    }
                }
            }
        }

        // ---- Today: live queue across four doctors ----
        $todayDoctors = collect([
            $this->doctorByName('Dr. Bilal Hussain'),
            $this->doctorByName('Dr. Usman Tariq'),
            $this->doctorByName('Dr. Fatima Khan'),
            $this->doctorByName('Dr. Ayesha Malik'),
        ])->filter();
        foreach ($todayDoctors as $tIndex => $doctor) {
            $slug = $doctor->department->slug;
            if (! isset($bank[$slug])) {
                continue;
            }
            $slots = collect($slotService->slotsFor($doctor, now()));
            $pastSlots = $slots->filter(fn ($s) => Carbon::parse($s['start'])->lt(now()))->values();
            $freeSlots = $slots->filter(fn ($s) => $s['available'])->values();

            // Re-run guards: slot availability changes after run 1 books
            // slots, so availability-based picks would drift and duplicate.
            // Key each today-block on its MARK note instead.
            $hasToday = fn (string $note) => Appointment::where('doctor_id', $doctor->id)
                ->whereDate('date', now()->toDateString())
                ->where('notes', $note)->exists();

            // Two completed earlier today.
            if (! $hasToday(self::MARK.' today')) {
                foreach ($pastSlots->take(2) as $k => $slot) {
                    $patient = $nextPatient();
                    $appointment = $this->appointmentFor($doctor, now(), $slot['start'], $patient,
                        ['department_id' => $doctor->department_id, 'slot_end' => $slot['end'], 'type' => 'consultation', 'fee' => $doctor->consultation_fee, 'status' => 'completed', 'notes' => self::MARK.' today', 'created_by' => $reception?->id]
                    );
                    $this->completeOpdJourney($appointment, $bank[$slug], $tIndex * 5 + $k);
                }
            }

            // One in consultation, two waiting, one confirmed upcoming.
            if (! $hasToday(self::MARK.' today queue')) {
                $queuePlan = ['in_consultation', 'waiting', 'waiting'];
                foreach ($queuePlan as $k => $visitStatus) {
                $slot = $freeSlots->get($k) ?? $pastSlots->get(2 + $k);
                if (! $slot) {
                    break;
                }
                $patient = $nextPatient();
                $appointment = $this->appointmentFor($doctor, now(), $slot['start'], $patient,
                    ['department_id' => $doctor->department_id, 'slot_end' => $slot['end'], 'type' => 'consultation', 'fee' => $doctor->consultation_fee, 'status' => 'checked_in', 'notes' => self::MARK.' today queue', 'created_by' => $reception?->id]
                );
                if (! $appointment->opdVisit) {
                    [$complaint] = $this->pick($bank[$slug], $tIndex + $k);
                    $visit = OpdVisit::createWithToken([
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient->id,
                        'doctor_id' => $doctor->id,
                        'visit_date' => now()->toDateString(),
                        'source' => 'appointment',
                        'status' => $visitStatus,
                        'checked_in_at' => now()->subMinutes(35 - $k * 10),
                        'started_at' => $visitStatus === 'in_consultation' ? now()->subMinutes(6) : null,
                        'chief_complaint' => $complaint,
                        'bp_systolic' => 118 + $k * 6, 'bp_diastolic' => 76 + $k * 3,
                        'temperature' => 98.4, 'pulse' => 76 + $k * 4, 'spo2' => 98,
                        'respiratory_rate' => 16, 'weight' => 65 + $k * 3, 'height' => 168,
                    ]);
                }
                }
            }
            if (! $hasToday(self::MARK.' today upcoming') && ($slot = $freeSlots->get(4))) {
                $patient = $nextPatient();
                $this->appointmentFor($doctor, now(), $slot['start'], $patient,
                    ['department_id' => $doctor->department_id, 'slot_end' => $slot['end'], 'type' => 'follow_up', 'fee' => $doctor->consultation_fee, 'status' => 'confirmed', 'notes' => self::MARK.' today upcoming', 'created_by' => $reception?->id]
                );
            }
        }

        // ---- Next 7 days: upcoming bookings ----
        foreach ($coreDoctors as $dIndex => $doctor) {
            for ($ahead = 1; $ahead <= 7; $ahead++) {
                if (($dIndex + $ahead) % 3 !== 0) {
                    continue;
                }
                $date = now()->addDays($ahead);
                if ($date->isSunday() || $doctor->isOnApprovedLeave($date)) {
                    continue;
                }
                // Re-run guard (availability drifts after run 1 books a slot).
                if (Appointment::where('doctor_id', $doctor->id)->whereDate('date', $date->toDateString())->where('notes', self::MARK.' upcoming booking')->exists()) {
                    continue;
                }
                $slot = collect($slotService->slotsFor($doctor, $date))->firstWhere('available', true);
                if (! $slot) {
                    continue;
                }
                $patient = $nextPatient();
                $this->appointmentFor($doctor, $date, $slot['start'], $patient, [
                        'department_id' => $doctor->department_id, 'slot_end' => $slot['end'],
                        'type' => $ahead % 3 === 0 ? 'follow_up' : 'consultation',
                        'fee' => $doctor->consultation_fee,
                        'status' => $ahead % 2 === 0 ? 'confirmed' : 'scheduled',
                        'notes' => self::MARK.' upcoming booking', 'created_by' => $reception?->id,
                    ]);
            }
        }
    }

    /** Build a completed OPD visit (vitals, prescription, requests, bill) for an appointment. */
    private function completeOpdJourney(Appointment $appointment, array $bank, int $seed): void
    {
        if ($appointment->opdVisit) {
            return;
        }
        [$complaint, $diagnosis, $meds, $labCode, $radCode] = $this->pick($bank, $seed);
        $date = Carbon::parse($appointment->date);
        $start = $date->copy()->setTimeFromTimeString(Carbon::parse($appointment->slot_start)->format('H:i:s'));

        $visit = OpdVisit::createWithToken([
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'doctor_id' => $appointment->doctor_id,
            'visit_date' => $date->toDateString(),
            'source' => 'appointment',
            'status' => 'completed',
            'checked_in_at' => $start->copy()->subMinutes(10),
            'started_at' => $start,
            'completed_at' => $start->copy()->addMinutes(12),
            'chief_complaint' => $complaint,
            'symptoms' => $complaint.'. No red-flag symptoms reported.',
            'bp_systolic' => 115 + ($seed % 5) * 5, 'bp_diastolic' => 75 + ($seed % 4) * 3,
            'temperature' => 98.2 + ($seed % 3) * 0.4, 'pulse' => 72 + ($seed % 6) * 3,
            'spo2' => 97 + ($seed % 3), 'respiratory_rate' => 15 + ($seed % 3),
            'weight' => 58 + ($seed % 12) * 2.5, 'height' => 160 + ($seed % 10),
            'diagnosis' => $diagnosis,
            'clinical_notes' => 'Explained the condition and treatment plan. Advised to return if symptoms worsen.',
            'follow_up_date' => $seed % 3 === 0 ? $date->copy()->addDays(14)->toDateString() : null,
        ]);
        $this->backdate($visit, $start);

        $prescription = Prescription::create([
            'opd_visit_id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'doctor_id' => $visit->doctor_id,
            'created_by' => $appointment->doctor->user_id,
        ]);
        foreach ($meds as $i => [$generic, $display, $dose, $freq, $days, $instructions, $qty]) {
            $prescription->items()->create([
                'medicine_name' => $display,
                'medicine_id' => $this->medicines[$generic]->id ?? null,
                'quantity' => $qty,
                'dosage' => $dose,
                'frequency' => $freq,
                'duration_days' => $days,
                'instructions' => $instructions,
                'sort_order' => $i,
            ]);
        }
        $this->backdate($prescription, $start->copy()->addMinutes(10));

        if ($labCode && isset($this->labTests[$labCode]) && $seed % 2 === 0) {
            $visit->requests()->create(['type' => 'lab', 'test_name' => $this->labTests[$labCode]->name, 'status' => 'pending', 'created_by' => $appointment->doctor->user_id]);
        }
        if ($radCode && isset($this->investigations[$radCode]) && $seed % 3 === 0) {
            $visit->requests()->create(['type' => 'radiology', 'test_name' => $this->investigations[$radCode]->name, 'status' => 'pending', 'created_by' => $appointment->doctor->user_id]);
        }

        $visit->ensureBill();
    }

    // ------------------------------------------------------------------
    // 9. Dispensing — OPD prescriptions, walk-ins, allergy override
    // ------------------------------------------------------------------

    private function seedDispensing(): void
    {
        $pharmacist = $this->user('pharmacist@hospital.local');
        if (! $pharmacist) {
            return;
        }
        $service = app(PharmacyService::class);
        Auth::login($pharmacist);

        // Dispense a spread of pending prescription items from recent visits.
        $items = PrescriptionItem::where('dispense_status', 'pending')
            ->whereNotNull('medicine_id')
            ->whereHas('prescription.visit', fn ($q) => $q->where('status', 'completed'))
            ->orderBy('id')->take(40)->get();
        foreach ($items as $index => $item) {
            if ($index % 5 === 4) {
                continue; // leave some pending in the queue
            }
            $medicine = $item->medicine;
            if (! $medicine) {
                continue;
            }
            $patient = $item->prescription->patient;
            $qty = (int) ($item->quantity ?: 10);
            if ($index % 4 === 3) {
                $qty = max(1, intdiv($qty, 2)); // partial dispense
            }
            try {
                $bill = $service->dispense(
                    medicine: $medicine,
                    quantity: $qty,
                    patient: $patient,
                    prescriptionItem: $item,
                    allergyOverrideReason: $this->allergyOverrideFor($patient, $medicine),
                );
                $visitDate = $item->prescription->visit?->visit_date;
                if ($visitDate) {
                    $this->backdate($bill, Carbon::parse($visitDate)->setTime(12, 30));
                }
            } catch (\Throwable) {
                // Stock/allergy guard rejected it — the queue keeps the item.
            }
        }

        // Allergy override showcase: penicillin-allergic patient, Amoxicillin
        // dispensed with a recorded doctor-confirmed reason (audited).
        $allergyItem = PrescriptionItem::where('medicine_name', 'like', '%Amoxicillin%')
            ->where('dispense_status', 'pending')
            ->whereHas('prescription.patient', fn ($q) => $q->where('allergies', 'like', '%Penicillin%'))
            ->first();
        if ($allergyItem && isset($this->medicines['Amoxicillin'])) {
            try {
                $service->dispense(
                    medicine: $this->medicines['Amoxicillin'],
                    quantity: (int) ($allergyItem->quantity ?: 15),
                    patient: $allergyItem->prescription->patient,
                    prescriptionItem: $allergyItem,
                    allergyOverrideReason: 'Doctor confirmed by phone — no suitable alternative in stock; patient kept under observation for 30 minutes, no reaction (demo).',
                );
            } catch (\Throwable) {
            }
        }

        // Walk-in counter sales.
        $walkIns = [
            ['Paracetamol', 20, 'Walk-in customer (demo)'],
            ['Oral Rehydration Salts', 4, 'Walk-in customer (demo)'],
            ['Cetirizine', 10, 'Walk-in customer (demo)'],
            ['Ibuprofen', 12, 'Walk-in customer (demo)'],
        ];
        foreach ($walkIns as $i => [$generic, $qty, $name]) {
            if (! isset($this->medicines[$generic])) {
                continue;
            }
            $already = \App\Models\PharmacyBill::where('walk_in_name', $name)
                ->whereHas('lines', fn ($q) => $q->where('medicine_id', $this->medicines[$generic]->id))
                ->exists();
            if ($already) {
                continue;
            }
            try {
                $bill = $service->dispense(medicine: $this->medicines[$generic], quantity: $qty, walkInName: $name);
                $this->backdate($bill, now()->subDays($i)->setTime(15, 20));
            } catch (\Throwable) {
            }
        }

        Auth::logout();
    }

    private function allergyOverrideFor(?Patient $patient, Medicine $medicine): ?string
    {
        if (! $patient || ! $medicine->allergy_group || ! $patient->allergies) {
            return null;
        }
        $conflict = \App\Support\AllergyChecker::conflict($patient, $medicine);

        return $conflict ? 'Doctor confirmed — benefit outweighs risk; patient counselled and observed (demo).' : null;
    }

    // ------------------------------------------------------------------
    // 10. Admissions — more active IPD + discharged history + transfers
    // ------------------------------------------------------------------

    private function seedAdmissions(): void
    {
        if (! Schema::hasTable('wards')) {
            return;
        }
        $service = app(AdmissionService::class);
        $reception = $this->receptionist();
        Auth::login($reception ?? $this->admin());

        $freeBed = function (string $wardName, string $bedNo) {
            $bed = Bed::whereHas('ward', fn ($q) => $q->where('name', $wardName))->where('bed_number', $bedNo)->first();

            return ($bed && $bed->status === 'available') ? $bed : null;
        };
        $patientByIndex = fn (int $i) => Patient::orderBy('id')->skip($i)->first();

        $admit = function (int $patientIdx, string $doctorName, string $wardName, string $bedNo, int $daysAgo, string $status, string $diagnosis, string $source = 'direct', int $deposit = 30000) use ($service, $freeBed, $patientByIndex) {
            $patient = $patientByIndex($patientIdx);
            $doctor = $this->doctorByName($doctorName);
            $bed = $freeBed($wardName, $bedNo);
            if (! $patient || ! $doctor || ! $bed) {
                return null;
            }
            if (Admission::where('patient_id', $patient->id)->exists()) {
                return Admission::where('patient_id', $patient->id)->latest('id')->first();
            }
            $admission = $service->admit([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'department_id' => $doctor->department_id,
                'bed_id' => $bed->id,
                'admitted_at' => now()->subDays($daysAgo)->setTime(11, 15),
                'admission_type' => $source === 'emergency' ? 'emergency' : 'elective',
                'source' => $source,
                'diagnosis' => $diagnosis,
                'reason' => $diagnosis,
                'attendant_name' => 'Family Member',
                'attendant_phone' => '0300-7654321',
                'attendant_relation' => 'Brother',
                'expected_discharge_at' => now()->addDays(2)->toDateString(),
                'deposit_amount' => $deposit,
                'deposit_method' => 'cash',
                'status' => $status,
            ]);
            $this->backdate($admission, now()->subDays($daysAgo)->setTime(11, 15));

            return $admission;
        };

        // Active admissions (bed board variety).
        $admit(14, 'Dr. Zainab Raza', 'Maternity Ward', '02', 1, 'under_observation', 'Postnatal care — mother and baby stable');
        $admit(16, 'Dr. Kamran Akhtar', 'Emergency Ward', '03', 0, 'under_treatment', 'Acute asthma — nebulisation and monitoring', 'emergency');
        $admit(18, 'Dr. Ahmed Raza', 'HDU', '02', 2, 'under_treatment', 'Heart failure — close monitoring', 'emergency', 50000);
        $admit(20, 'Dr. Faisal Mahmood', 'Medical Ward A', '05', 3, 'admitted', 'Acute pancreatitis — conservative management');
        $admit(22, 'Dr. Nadia Aslam', 'Surgical Ward B', '02', 4, 'discharge_planned', 'Post-hernia repair — recovering well', 'opd');
        $admit(24, 'Dr. Bilal Hussain', 'Medical Ward A', '10', 5, 'admitted', 'Dengue fever — platelet monitoring');

        // Transfer history: HDU patient stepped down to Medical Ward.
        $stepDown = Admission::active()->whereHas('ward', fn ($q) => $q->where('name', 'HDU'))->first();
        if ($stepDown && $stepDown->bedTransfers()->count() === 1) {
            $target = $freeBed('Medical Ward A', '04');
            if ($target) {
                $service->transfer($stepDown, $target->id, 'Stepped down from HDU — stable for 24 hours (demo)');
            }
        }

        // Discharged history (admit backdated, discharge via service).
        $discharged = [
            [26, 'Dr. Usman Tariq', 'Surgical Ward B', '09', 9, 4, 'Fracture fixation — discharged with crutches and physiotherapy plan. Review in OPD after 2 weeks.', 'stable'],
            [28, 'Dr. Fatima Khan', 'Maternity Ward', '05', 7, 3, 'Normal delivery — mother and baby discharged in good health. Postnatal visit after 1 week.', 'stable'],
            [30, 'Dr. Bilal Hussain', 'Medical Ward A', '02', 12, 6, 'Pneumonia treated with IV antibiotics — afebrile 48 hours. Oral antibiotics for 5 more days.', 'improved'],
        ];
        foreach ($discharged as [$pIdx, $doctorName, $wardName, $bedNo, $admitDaysAgo, $stayDays, $summary, $condition]) {
            $admission = $admit($pIdx, $doctorName, $wardName, $bedNo, $admitDaysAgo, 'admitted', 'Demo discharged case');
            if ($admission && $admission->isActive()) {
                $service->discharge($admission, [
                    'outcome' => 'discharged',
                    'discharge_summary' => $summary,
                    'discharge_condition' => $condition,
                    'follow_up_date' => now()->addDays(7)->toDateString(),
                    'discharged_at' => now()->subDays($admitDaysAgo - $stayDays)->setTime(12, 0),
                ]);
                // Housekeeping finished: bed back to available.
                $admission->bed?->update(['status' => 'available']);
            }
        }

        // Portal patient's historical discharged admission (discharge summary
        // visible in the portal) — created directly because he also has a
        // current active admission from DemoSeeder.
        $portalPatient = Patient::orderBy('id')->first();
        if ($portalPatient && ! Admission::where('patient_id', $portalPatient->id)->where('status', 'discharged')->exists()) {
            $bed = Bed::whereHas('ward', fn ($q) => $q->where('name', 'Medical Ward A'))->where('bed_number', '07')->first();
            $doctor = $this->doctorByName('Dr. Ahmed Raza');
            if ($bed && $doctor) {
                $historical = Admission::create([
                    'patient_id' => $portalPatient->id,
                    'doctor_id' => $doctor->id,
                    'department_id' => $doctor->department_id,
                    'ward_id' => $bed->ward_id,
                    'bed_id' => $bed->id,
                    'admitted_at' => now()->subDays(24)->setTime(10, 0),
                    'admission_type' => 'emergency',
                    'source' => 'emergency',
                    'diagnosis' => 'Chest pain — observation and cardiac workup',
                    'reason' => 'Chest pain — observation and cardiac workup',
                    'attendant_name' => 'Family Member',
                    'attendant_phone' => '0301-2345678',
                    'attendant_relation' => 'Son',
                    'deposit_amount' => 25000,
                    'deposit_method' => 'cash',
                    'status' => 'discharged',
                    'discharged_at' => now()->subDays(20)->setTime(13, 30),
                    'discharge_summary' => 'Admitted with chest pain. ECG and troponin normal; observed for 4 days. Discharged stable on cardiac medicines with OPD follow-up after 2 weeks.',
                    'discharge_condition' => 'stable',
                    'follow_up_date' => now()->subDays(6)->toDateString(),
                    'created_by' => $reception?->id,
                ]);
                $historical->bedTransfers()->create([
                    'from_bed_id' => null, 'to_bed_id' => $bed->id,
                    'from_ward_id' => null, 'to_ward_id' => $bed->ward_id,
                    'transferred_at' => $historical->admitted_at,
                    'transferred_by' => $reception?->id,
                    'reason' => 'Initial bed allocation on admission',
                ]);
                $this->backdate($historical, now()->subDays(24)->setTime(10, 0));
            }
        }

        Auth::logout();
    }

    // ------------------------------------------------------------------
    // 11. Nursing — vitals, orders + MAR, IO, notes, handovers
    // ------------------------------------------------------------------

    private function seedNursing(): void
    {
        $nurse = $this->user('nurse@hospital.local');
        if (! $nurse) {
            return;
        }
        $pharmacy = app(PharmacyService::class);

        foreach (Admission::active()->orderBy('id')->get() as $idx => $admission) {
            if ($admission->vitals()->exists()) {
                continue;
            }
            $base = $admission->admitted_at->copy()->addHours(1);
            $series = [
                [140, 90, 101.8, 108, 93, 23, 4, 168],
                [134, 86, 100.9, 100, 94, 21, 3, 155],
                [128, 84, 100.2, 94, 95, 20, 3, 148],
                [124, 80, 99.5, 88, 96, 18, 2, 140],
                [121, 78, 98.9, 84, 97, 17, 1, 132],
                [119, 76, 98.4, 80, 98, 16, 1, 126],
            ];
            foreach ($series as $i => [$sys, $dia, $temp, $pulse, $spo2, $rr, $pain, $sugar]) {
                $at = $base->copy()->addHours($i * 6);
                if ($at->gt(now()->subMinutes(30))) {
                    $at = now()->subMinutes(30 + ($idx * 5) + $i * 2);
                }
                NursingVital::create([
                    'admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'recorded_at' => $at,
                    'bp_systolic' => $sys, 'bp_diastolic' => $dia, 'temperature_f' => $temp,
                    'pulse' => $pulse, 'spo2' => $spo2, 'respiratory_rate' => $rr,
                    'weight_kg' => 62 + ($idx % 5) * 4, 'pain_score' => $pain, 'blood_sugar' => $sugar,
                ]);
            }

            NursingNote::create([
                'admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'shift' => 'morning',
                'recorded_at' => now()->subHours(6),
                'note' => 'Patient comfortable and cooperative. IV line patent, fluids running as prescribed. Oral intake encouraged.',
            ]);
            NursingNote::create([
                'admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'shift' => 'evening',
                'recorded_at' => now()->subHours(2),
                'note' => 'Vitals stable. Family updated. Ambulated in the ward with assistance.',
            ]);

            $order = DoctorOrder::create([
                'admission_id' => $admission->id, 'doctor_id' => $admission->doctor_id, 'ordered_by' => $nurse->id,
                'medicine' => 'Ceftriaxone', 'medicine_id' => $this->medicines['Ceftriaxone']->id ?? null,
                'dose' => '1g IV', 'frequency' => 'twice_daily',
                'instructions' => 'Slow IV over 30 minutes', 'start_at' => now()->subHours(12),
                'quantity' => 6, 'status' => 'active',
            ]);
            $order->generateDoses();
            $order2 = DoctorOrder::create([
                'admission_id' => $admission->id, 'doctor_id' => $admission->doctor_id, 'ordered_by' => $nurse->id,
                'medicine' => 'Paracetamol', 'medicine_id' => $this->medicines['Paracetamol']->id ?? null,
                'dose' => '500mg, 1 tab', 'frequency' => 'three_times',
                'instructions' => 'After food, for fever/pain', 'start_at' => now()->subHours(12),
                'quantity' => 12, 'status' => 'active',
            ]);
            $order2->generateDoses();

            foreach ($admission->administrations()->where('status', 'scheduled')->orderBy('scheduled_at')->take(3)->get() as $dose) {
                $dose->update(['status' => 'given', 'given_at' => $dose->scheduled_at->copy()->addMinutes(8), 'administered_by' => $nurse->id]);
            }
            $missed = $admission->administrations()->where('status', 'scheduled')->where('scheduled_at', '<', now())->orderBy('scheduled_at')->first();
            if ($missed) {
                $missed->update(['status' => 'missed', 'administered_by' => $nurse->id, 'notes' => 'Patient was in radiology at dose time — doctor informed']);
            }

            IntakeOutputRecord::create(['admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'recorded_at' => now()->subHours(5), 'type' => 'intake', 'item' => 'IV fluids (Normal Saline)', 'volume_ml' => 1000]);
            IntakeOutputRecord::create(['admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'recorded_at' => now()->subHours(4), 'type' => 'intake', 'item' => 'Oral fluids + soup', 'volume_ml' => 350]);
            IntakeOutputRecord::create(['admission_id' => $admission->id, 'recorded_by' => $nurse->id, 'recorded_at' => now()->subHours(3), 'type' => 'output', 'item' => 'Urine', 'volume_ml' => 650]);

            ProgressNote::create([
                'admission_id' => $admission->id, 'doctor_id' => $admission->doctor_id, 'recorded_by' => $nurse->id,
                'recorded_at' => now()->subHours(4),
                'note' => 'Morning round: patient improving, fever settling. Continue antibiotics and fluids. Repeat CBC tomorrow. Discharge planning started with family.',
            ]);

            ShiftHandover::create([
                'admission_id' => $admission->id, 'ward_id' => $admission->ward_id, 'recorded_by' => $nurse->id,
                'shift' => 'evening', 'recorded_at' => now()->subMinutes(35),
                'note' => 'Night shift: IV finishes around 3 AM. Re-check temperature at 2 AM. Inform duty doctor if SpO2 falls below 94%.',
            ]);
        }

        // Pharmacy dispenses two IPD doctor orders (stock + bill linkage).
        $pharmacist = $this->user('pharmacist@hospital.local');
        if ($pharmacist) {
            Auth::login($pharmacist);
            $orders = DoctorOrder::where('status', 'active')->whereNotNull('medicine_id')
                ->where('dispense_status', 'pending')->orderBy('id')->take(2)->get();
            foreach ($orders as $order) {
                try {
                    $pharmacy->dispense(
                        medicine: $order->medicineModel ?? Medicine::find($order->medicine_id),
                        quantity: (int) ($order->quantity ?: 6),
                        patient: $order->admission->patient,
                        doctorOrder: $order,
                    );
                } catch (\Throwable) {
                }
            }
            Auth::logout();
        }
    }

    // ------------------------------------------------------------------
    // 12. Emergency — today's queue + past dispositions
    // ------------------------------------------------------------------

    private function seedEmergency(): void
    {
        if (! Schema::hasTable('emergency_visits')) {
            return;
        }
        $reception = $this->receptionist();
        $erDoctor = $this->doctorByName('Dr. Kamran Akhtar') ?? Doctor::orderBy('id')->first();

        $makeVisit = function (Patient $patient, string $triage, string $complaint, string $mode, Carbon $arrivedAt, string $status, array $vitals, ?string $outcomeNote = null) use ($erDoctor, $reception) {
            $existing = EmergencyVisit::where('patient_id', $patient->id)
                ->where('chief_complaint', $complaint)
                ->whereDate('arrived_at', $arrivedAt->toDateString())->first();
            if ($existing) {
                return $existing;
            }
            $visit = EmergencyVisit::create([
                'patient_id' => $patient->id,
                'arrived_at' => $arrivedAt,
                'arrival_mode' => $mode,
                'chief_complaint' => $complaint,
                'triage_level' => $triage,
                'status' => $status,
                'outcome' => in_array($status, ['discharged', 'admitted', 'sent_to_opd', 'transferred_out'], true) ? $status : null,
                'disposition_notes' => $outcomeNote,
                'disposed_at' => $outcomeNote ? $arrivedAt->copy()->addHours(2) : null,
                'er_doctor_id' => $erDoctor?->id,
                'age_approx' => $patient->age,
                'created_by' => $reception?->id,
                ...$vitals,
            ]);
            EmergencyNote::create([
                'emergency_visit_id' => $visit->id, 'note_type' => 'triage',
                'note' => 'Triaged as '.$visit->triageLabel().'. Complaint: '.$complaint,
                'recorded_by' => $reception?->id, 'recorded_at' => $arrivedAt,
            ]);
            if ($outcomeNote) {
                EmergencyNote::create([
                    'emergency_visit_id' => $visit->id, 'note_type' => 'disposition',
                    'note' => $outcomeNote,
                    'recorded_by' => $reception?->id, 'recorded_at' => $arrivedAt->copy()->addHours(2),
                ]);
            }

            return $visit;
        };

        $patientAt = fn (int $i) => Patient::orderBy('id')->skip($i)->first();
        $vitals = fn (int $sys, int $dia, float $temp, int $pulse, int $spo2, int $rr) => [
            'bp_systolic' => $sys, 'bp_diastolic' => $dia, 'temperature_f' => $temp,
            'pulse' => $pulse, 'spo2' => $spo2, 'respiratory_rate' => $rr,
        ];

        // Today's queue.
        if ($p = $patientAt(32)) {
            $makeVisit($p, 'critical', 'Severe breathlessness — known asthma', 'ambulance', now()->subMinutes(25), 'in_treatment', $vitals(140, 90, 98.6, 118, 89, 28));
        }
        if ($p = $patientAt(34)) {
            $makeVisit($p, 'urgent', 'Abdominal pain with vomiting', 'walk_in', now()->subMinutes(50), 'waiting', $vitals(110, 72, 100.4, 102, 97, 19));
        }
        if ($p = $patientAt(36)) {
            $makeVisit($p, 'stable', 'Sprained ankle — sports injury', 'walk_in', now()->subMinutes(70), 'waiting', $vitals(118, 76, 98.2, 80, 99, 15));
        }
        if ($p = $patientAt(38)) {
            $makeVisit($p, 'urgent', 'Child with high fever 104°F', 'walk_in', now()->subMinutes(15), 'in_treatment', $vitals(100, 65, 104.0, 130, 96, 24));
        }

        // Past dispositions (last 7 days).
        $past = [
            [40, 1, 'stable', 'Minor head injury — observed, CT normal', 'walk_in', 'discharged', 'Discharged home with head-injury advice sheet. Return if vomiting or drowsiness.', $vitals(120, 78, 98.4, 82, 99, 16)],
            [42, 2, 'urgent', 'Road traffic accident — forearm fracture', 'ambulance', 'sent_to_opd', 'Splint applied, sent to Orthopedics OPD for cast and follow-up.', $vitals(115, 74, 98.2, 96, 98, 18)],
            [44, 3, 'critical', 'Chest pain — ECG changes', 'ambulance', 'admitted', 'Admitted to HDU under Cardiology for monitoring and serial troponin.', $vitals(155, 98, 98.4, 110, 94, 22)],
            [46, 4, 'stable', 'Dog bite — wound cleaned', 'walk_in', 'discharged', 'Wound washed, first anti-rabies vaccine given. Vaccination card issued.', $vitals(118, 76, 98.6, 84, 99, 16)],
            [48, 5, 'urgent', 'Severe dehydration — gastroenteritis', 'walk_in', 'discharged', 'IV fluids given, improved. Discharged with ORS and diet advice.', $vitals(98, 62, 100.8, 108, 97, 20)],
            [50, 6, 'critical', 'Stroke symptoms — facial droop', 'ambulance', 'transferred_out', 'CT done; transferred to tertiary centre for thrombolysis window care.', $vitals(170, 100, 98.2, 88, 96, 18)],
        ];
        foreach ($past as [$pIdx, $daysAgo, $triage, $complaint, $mode, $status, $note, $v]) {
            if ($p = $patientAt($pIdx)) {
                $makeVisit($p, $triage, $complaint, $mode, now()->subDays($daysAgo)->setTime(14, 20), $status, $v, $note);
            }
        }
    }

    // ------------------------------------------------------------------
    // 13. Lab orders — every workflow state, verified history, critical
    // ------------------------------------------------------------------

    private function seedLabOrders(): void
    {
        $labTech = $this->user('laboratory-technician@hospital.local');
        $pathologist = $this->user('pathologist@hospital.local');
        if (! $labTech || ! $pathologist) {
            return;
        }
        $service = app(LabService::class);
        $doctor = $this->doctorByName('Dr. Bilal Hussain') ?? Doctor::orderBy('id')->first();

        // Value bank per parameter-name fragment (realistic results).
        $valuesFor = function ($item, array $overrides = []) {
            $bank = [
                'Haemoglobin' => '11.8', 'WBC' => '9.6', 'Platelets' => '210', 'ESR' => '22', 'RBC' => '4.4',
                'Cholesterol' => '186', 'Triglycerides' => '142', 'HDL' => '46', 'LDL' => '118',
                'ALT' => '38', 'AST' => '31', 'Bilirubin' => '0.9', 'Glucose' => '104', 'CRP' => '18',
                'Pus Cells' => '3', 'Protein' => '10', 'HbA1c' => '7.4',
                'Sodium' => '139', 'Potassium' => '4.4', 'Chloride' => '102',
                'Urea' => '28', 'Creatinine' => '0.9', 'NS1' => '0.4', 'Typhidot' => '0.3',
                'Group Code' => '2', 'Prothrombin' => '12.4', 'INR' => '1.05', 'HBsAg' => '0.2', 'HCV' => '0.2',
            ];
            $values = [];
            foreach ($item->test->parameters as $parameter) {
                $value = '10';
                foreach ($bank as $fragment => $bankValue) {
                    if (str_contains($parameter->name, $fragment)) {
                        $value = $bankValue;
                        break;
                    }
                }
                foreach ($overrides as $fragment => $override) {
                    if (str_contains($parameter->name, $fragment)) {
                        $value = $override;
                    }
                }
                $values[$parameter->id] = $value;
            }

            return $values;
        };

        $runOrder = function (Patient $patient, string $code, string $targetState, int $daysAgo, array $overrides = [], string $source = 'direct', ?int $admissionId = null, string $priority = 'routine') use ($service, $labTech, $pathologist, $doctor, $valuesFor) {
            if (! isset($this->labTests[$code])) {
                return null;
            }
            $test = $this->labTests[$code];
            $marker = self::MARK.' lab '.$code.' '.$targetState.' d'.$daysAgo;
            if (LabOrder::where('patient_id', $patient->id)->where('notes', $marker)->exists()) {
                return null;
            }
            $at = now()->subDays($daysAgo)->setTime(10, 15);

            Auth::login($labTech);
            $order = $service->createOrder($patient, [$test->id], $doctor, $source, null, $admissionId, $priority, $marker);
            $item = $order->items->first();

            if ($targetState !== 'ordered') {
                $service->collectSample($item);
                $item->forceFill(['sample_collected_at' => $at->copy()->addMinutes(20)])->saveQuietly();
            }
            if (in_array($targetState, ['processing', 'result_entered', 'verified'], true)) {
                $service->startProcessing($item->fresh());
            }
            if (in_array($targetState, ['result_entered', 'verified'], true)) {
                $service->enterResults($item->fresh(), $valuesFor($item, $overrides));
                $item->forceFill(['result_entered_at' => $at->copy()->addHours(2)])->saveQuietly();
            }
            if ($targetState === 'verified') {
                Auth::login($pathologist);
                $service->verify($item->fresh());
                $item->forceFill(['verified_at' => $at->copy()->addHours(3)])->saveQuietly();
            }
            Auth::logout();
            $this->backdate($order, $at);
            $this->backdate($item->fresh(), $at);

            return $order;
        };

        $patientAt = fn (int $i) => Patient::orderBy('id')->skip($i)->first();
        $portalPatient = Patient::orderBy('id')->first();

        // Portal patient: verified CBC (visible in portal).
        if ($portalPatient) {
            $runOrder($portalPatient, 'CBC', 'verified', 3);
            $runOrder($portalPatient, 'HBA1C', 'verified', 3, ['HbA1c' => '7.8']);
        }

        // Verified history across the last two weeks.
        $verifiedPlan = [
            [5, 'LIPID', 12, []], [7, 'LFT', 10, []], [9, 'BSF', 8, ['Glucose' => '168']],
            [11, 'URE', 6, []], [13, 'RFT', 5, []], [15, 'CBC', 4, ['Haemoglobin' => '10.4', 'WBC' => '12.8']],
            [17, 'DENGUE', 3, ['NS1' => '2.6']], [19, 'TYPHI', 2, ['Typhidot' => '1.8']],
            [21, 'BGROUP', 2, []], [23, 'PTINR', 1, []], [25, 'HBSAG', 1, []], [27, 'HCV', 1, []],
        ];
        foreach ($verifiedPlan as [$pIdx, $code, $daysAgo, $overrides]) {
            if ($p = $patientAt($pIdx)) {
                $runOrder($p, $code, 'verified', $daysAgo, $overrides);
            }
        }

        // Critical verified result (potassium 6.9) — flagged + doctor notified.
        if ($p = $patientAt(29)) {
            $runOrder($p, 'ELECT', 'verified', 0, ['Potassium' => '6.9', 'Sodium' => '131'], 'direct', null, 'urgent');
        }

        // In-flight states today.
        if ($p = $patientAt(31)) {
            $runOrder($p, 'CBC', 'result_entered', 0, ['Haemoglobin' => '9.6', 'WBC' => '15.2']);
        }
        if ($p = $patientAt(33)) {
            $runOrder($p, 'CRP', 'processing', 0);
        }
        if ($p = $patientAt(35)) {
            $runOrder($p, 'LFT', 'sample_collected', 0);
        }
        if ($p = $patientAt(37)) {
            $runOrder($p, 'BSF', 'ordered', 0, [], 'direct', null, 'urgent');
        }

        // IPD lab orders for two admitted patients.
        foreach (Admission::active()->orderBy('id')->skip(2)->take(2)->get() as $k => $admission) {
            $runOrder($admission->patient, $k === 0 ? 'CBC' : 'ELECT', 'verified', 1, [], 'ipd', $admission->id);
        }
    }

    // ------------------------------------------------------------------
    // 14. Radiology studies — verified reports, scheduled, pending
    // ------------------------------------------------------------------

    private function seedRadiologyStudies(): void
    {
        $radTech = $this->user('radiology-technician@hospital.local');
        $radiologist = $this->user('radiologist@hospital.local');
        $reception = $this->receptionist();
        if (! $radTech || ! $radiologist) {
            return;
        }
        $service = app(RadiologyService::class);
        $doctor = $this->doctorByName('Dr. Bilal Hussain') ?? Doctor::orderBy('id')->first();
        $patientAt = fn (int $i) => Patient::orderBy('id')->skip($i)->first();

        $makeImage = function (string $label) {
            $tmp = tempnam(sys_get_temp_dir(), 'radpro').'.png';
            $img = imagecreatetruecolor(480, 360);
            $bg = imagecolorallocate($img, 15, 42, 74);
            imagefill($img, 0, 0, $bg);
            $line = imagecolorallocate($img, 200, 220, 235);
            imageellipse($img, 240, 170, 260, 200, $line);
            imageellipse($img, 240, 170, 170, 130, $line);
            imagestring($img, 5, 150, 320, $label, $line);
            imagepng($img, $tmp);
            imagedestroy($img);

            return new UploadedFile($tmp, 'demo-scan.png', 'image/png', null, true);
        };

        $runStudy = function (Patient $patient, string $code, string $targetState, int $daysAgo, string $indication, ?array $report = null, bool $withImage = false, string $source = 'direct', ?int $admissionId = null) use ($service, $radTech, $radiologist, $reception, $doctor, $makeImage) {
            if (! isset($this->investigations[$code])) {
                return null;
            }
            $inv = $this->investigations[$code];
            $marker = self::MARK.' rad '.$code.' '.$targetState.' d'.$daysAgo;
            if (RadiologyStudy::where('patient_id', $patient->id)->where('notes', $marker)->exists()) {
                return null;
            }
            $at = now()->subDays($daysAgo)->setTime(11, 30);

            Auth::login($reception ?? $radTech);
            $study = $service->createStudy($patient, $inv, $doctor, $source, null, $admissionId, 'routine', $indication);
            $study->forceFill(['notes' => $marker])->saveQuietly();

            if ($targetState === 'scheduled') {
                $service->schedule($study, now()->addDay()->setTime(10, 30), $inv->default_room ?? 'US-1', $inv->duration_minutes);
            }
            if (in_array($targetState, ['performed', 'reported', 'verified'], true)) {
                $service->schedule($study, $at, $inv->default_room ?? 'X-Ray 1', $inv->duration_minutes);
                Auth::login($radTech);
                $service->perform($study->fresh());
                $study->forceFill(['performed_at' => $at->copy()->addMinutes(15)])->saveQuietly();
                if ($withImage) {
                    $service->uploadImage($study->fresh(), $makeImage(strtoupper($code).' - DEMO'));
                }
            }
            if (in_array($targetState, ['reported', 'verified'], true) && $report) {
                Auth::login($radiologist);
                $service->saveReport($study->fresh(), $report[0], $report[1], $report[2] ?? false, $report[3] ?? null);
            }
            if ($targetState === 'verified') {
                $service->verify($study->fresh());
                $study->report?->forceFill(['verified_at' => $at->copy()->addHours(2)])->saveQuietly();
            }
            Auth::logout();
            $this->backdate($study->fresh(), $at);

            return $study;
        };

        if ($p = $patientAt(6)) {
            $runStudy($p, 'US-ABD', 'verified', 4, 'Right upper quadrant pain — ? gallstones', [
                'Liver is normal in size and echotexture. Gallbladder is distended with multiple echogenic calculi, largest 9 mm. No wall thickening. CBD is not dilated. Spleen, pancreas and both kidneys are unremarkable.',
                'Cholelithiasis without sonographic signs of acute cholecystitis.',
            ], true);
        }
        if ($p = $patientAt(8)) {
            $runStudy($p, 'MRI-BRAIN', 'verified', 6, 'Recurrent headaches — rule out structural cause', [
                'No mass lesion, infarct or haemorrhage. Ventricles and sulci are normal for age. No abnormal enhancement. Posterior fossa structures are unremarkable.',
                'Normal MRI brain study.',
            ], true);
        }
        if ($p = $patientAt(10)) {
            $runStudy($p, 'XR-KNEE', 'verified', 3, 'Knee pain while walking', [
                'Joint space narrowing in the medial compartment with marginal osteophytes. No fracture or dislocation. No joint effusion.',
                'Moderate osteoarthritis of the knee.',
            ]);
        }
        if ($p = $patientAt(12)) {
            $runStudy($p, 'US-OBS', 'verified', 2, 'Antenatal scan — 24 weeks', [
                'Single live intrauterine pregnancy. Fetal cardiac activity present. Placenta is fundal, clear of the os. Liquor volume is adequate. No gross congenital anomaly seen.',
                'Single live pregnancy, gestational age consistent with dates.',
            ], true);
        }
        if ($p = $patientAt(14)) {
            $runStudy($p, 'CT-CHEST', 'reported', 0, 'Persistent cough — ? consolidation', [
                'Patchy consolidation in the right lower lobe. No pleural effusion. Mediastinal structures are unremarkable.',
                'Right lower lobe consolidation — likely infective. Clinical correlation advised.',
            ]);
        }
        if ($p = $patientAt(16)) {
            $runStudy($p, 'XR-LS', 'performed', 0, 'Lower back pain with leg radiation');
        }
        if ($p = $patientAt(18)) {
            $runStudy($p, 'US-PELVIS', 'scheduled', 0, 'Irregular periods — pelvic assessment');
        }
        if ($p = $patientAt(20)) {
            $runStudy($p, 'ECG', 'requested', 0, 'Chest discomfort on exertion');
        }
        if ($p = $patientAt(22)) {
            $runStudy($p, 'MRI-KNEE', 'verified', 8, 'Knee injury — ? meniscal tear', [
                'Complex tear of the posterior horn of the medial meniscus. ACL is intact. Mild joint effusion. Cartilage thinning in the medial compartment.',
                'Medial meniscus posterior horn tear with mild effusion.',
            ]);
        }
        if ($p = $patientAt(24)) {
            $runStudy($p, 'XR-ABD', 'verified', 5, 'Abdominal distension — rule out obstruction', [
                'No dilated bowel loops. No free air under the diaphragm. No abnormal calcification.',
                'No radiographic evidence of bowel obstruction.',
            ]);
        }
    }

    // ------------------------------------------------------------------
    // 15. OT — third theatre, past-week surgeries, upcoming list
    // ------------------------------------------------------------------

    private function seedSurgeries(): void
    {
        $otManager = $this->user('operation-theatre-manager@hospital.local');
        $nurse = $this->user('nurse@hospital.local');
        $surgeon = $this->doctorByName('Dr. Nadia Aslam') ?? $this->doctorByName('Dr. Usman Tariq');
        $ortho = $this->doctorByName('Dr. Usman Tariq');
        $gynae = $this->doctorByName('Dr. Fatima Khan');
        $anaesthetist = $this->doctorByName('Dr. Kamran Akhtar') ?? Doctor::orderByDesc('id')->first();
        if (! $otManager || ! $surgeon) {
            return;
        }
        $service = app(SurgeryService::class);

        $ot3 = OperationTheatre::firstOrCreate(['name' => 'OT-3'], ['type' => 'Emergency & Minor OT', 'status' => 'active']);
        $ot1 = OperationTheatre::where('name', 'OT-1')->first();
        $ot2 = OperationTheatre::where('name', 'OT-2')->first();

        // Billing service catalog entries so OT charges collect cleanly.
        foreach ([
            ['Caesarean Section', 'OT-CSECTION', 6500000],
            ['Inguinal Hernia Repair', 'OT-HERNIA', 4500000],
            ['ORIF Femur Fixation', 'OT-ORIF', 7500000],
            ['Phaco Cataract Surgery', 'OT-CATARACT', 3500000],
            ['Emergency Laparotomy', 'OT-LAPAROTOMY', 8000000],
        ] as [$name, $code, $price]) {
            BillingServiceModel::firstOrCreate(['name' => $name], [
                'code' => $code, 'category' => 'OT', 'price_paisa' => $price, 'is_active' => true,
            ]);
        }

        $runSurgery = function (Patient $patient, string $procedure, Doctor $surgeonDoc, OperationTheatre $theatre, Carbon $scheduledAt, int $minutes, string $type, bool $complete, ?string $findings = null) use ($service, $otManager, $nurse, $anaesthetist) {
            $marker = self::MARK.' surgery '.$procedure.' '.$scheduledAt->toDateString();
            if (Surgery::where('patient_id', $patient->id)->where('procedure_name', $procedure)
                ->whereDate('scheduled_at', $scheduledAt->toDateString())->exists()) {
                return null;
            }
            Auth::login($otManager);
            $surgery = $service->schedule([
                'patient_id' => $patient->id,
                'admission_id' => $patient->activeAdmission?->id,
                'operation_theatre_id' => $theatre->id,
                'procedure_name' => $procedure,
                'surgeon_id' => $surgeonDoc->id,
                'anaesthetist_id' => $anaesthetist?->id,
                'scrub_nurse_id' => $nurse?->id,
                'type' => $type,
                'scheduled_at' => $scheduledAt,
                'expected_minutes' => $minutes,
            ]);
            Auth::login($nurse ?? $otManager);
            foreach (array_keys(Surgery::CHECKLIST) as $key) {
                $service->tickChecklist($surgery, $key, true);
            }
            if ($complete) {
                Auth::login($surgeonDoc->user ?? $otManager);
                $service->start($surgery->fresh());
                $service->complete($surgery->fresh(), [
                    'findings' => $findings ?? 'Procedure completed uneventfully.',
                    'complications' => null,
                    'post_op_instructions' => 'Monitor vitals hourly. IV fluids and analgesia as prescribed. Review by surgeon in the evening round.',
                    'post_op_bed_id' => $patient->activeAdmission?->bed_id,
                ]);
                $surgery->fresh()->update([
                    'started_at' => $scheduledAt->copy()->addMinutes(5),
                    'ended_at' => $scheduledAt->copy()->addMinutes($minutes - 5),
                ]);
            }
            Auth::logout();
            $this->backdate($surgery->fresh(), $scheduledAt->copy()->subHours(2));

            return $surgery;
        };

        $patientAt = fn (int $i) => Patient::orderBy('id')->skip($i)->first();

        if ($ot2 && $gynae && ($p = $patientAt(28))) {
            $runSurgery($p, 'Caesarean Section', $gynae, $ot2, now()->subDays(4)->setTime(9, 0), 60, 'elective', true,
                'Lower segment caesarean section. Healthy baby delivered, Apgar 9/10. Uterus contracted well. Minimal blood loss.');
        }
        if ($ot1 && ($p = $patientAt(22))) {
            $runSurgery($p, 'Inguinal Hernia Repair', $surgeon, $ot1, now()->subDays(4)->setTime(12, 0), 75, 'elective', true,
                'Right inguinal hernia repaired with mesh. Sac dissected and reduced. Wound closed in layers.');
        }
        if ($ot1 && $ortho && ($p = $patientAt(26))) {
            $runSurgery($p, 'ORIF Femur Fixation', $ortho, $ot1, now()->subDays(9)->setTime(10, 0), 120, 'emergency', true,
                'Interlocking nail inserted for mid-shaft femur fracture. Alignment satisfactory on image intensifier.');
        }
        if ($ot3 && ($p = $patientAt(40))) {
            $runSurgery($p, 'Emergency Laparotomy', $surgeon, $ot3, now()->subDays(2)->setTime(23, 30), 110, 'emergency', true,
                'Perforated duodenal ulcer repaired with omental patch. Peritoneal lavage done. Drain placed.');
        }
        // Upcoming list (tomorrow + day after) with partial checklists.
        if ($ot2 && ($p = $patientAt(44))) {
            $upcoming = $runSurgery($p, 'Phaco Cataract Surgery', $this->doctorByName('Dr. Rabia Anwar') ?? $surgeon, $ot2, now()->addDay()->setTime(10, 0), 45, 'elective', false);
            if ($upcoming) {
                Auth::login($nurse ?? $otManager);
                $service->tickChecklist($upcoming, 'consent_signed', false);
                Auth::logout();
            }
        }
        if ($ot1 && ($p = $patientAt(46))) {
            $runSurgery($p, 'Laparoscopic Cholecystectomy', $surgeon, $ot1, now()->addDays(2)->setTime(9, 30), 90, 'elective', false);
        }
    }

    // ------------------------------------------------------------------
    // 16. Billing — invoices from every journey, baqaya aging, examples
    // ------------------------------------------------------------------

    private function seedBilling(): void
    {
        $cashier = $this->cashier();
        if (! $cashier) {
            return;
        }
        $billing = app(BillingService::class);
        Auth::login($cashier);

        // OPD invoices for completed visits (paid / partial / unpaid mix,
        // backdated to the visit so reports + aging look real).
        $visits = OpdVisit::where('status', 'completed')
            ->whereHas('appointment', fn ($q) => $q->where('notes', 'like', self::MARK.'%'))
            ->orderBy('visit_date')->get();
        foreach ($visits as $index => $visit) {
            // Re-run guard: createInvoice() would open an empty supplementary
            // invoice for already-paid visits, inflating counts each run.
            if (BillingInvoice::where('opd_visit_id', $visit->id)->exists()) {
                continue;
            }
            $invoice = $billing->createInvoice($visit->patient, null, $visit, $cashier);
            $visitDate = Carbon::parse($visit->visit_date);
            if ((int) $invoice->total_paisa <= 0) {
                continue;
            }
            if ($invoice->payments()->exists()) {
                continue;
            }
            $roll = $index % 10;
            if ($roll <= 6) {
                $billing->recordPayment($invoice, $invoice->balancePaisa(), $index % 3 === 0 ? 'card' : 'cash', $cashier, $visitDate->toDateString(), $index % 3 === 0 ? 'DEMO-CARD-'.$index : null);
            } elseif ($roll <= 8) {
                $billing->recordPayment($invoice, intdiv($invoice->balancePaisa(), 2), 'cash', $cashier, $visitDate->toDateString());
            }
            // roll 9: left unpaid (baqaya)
            $invoice->forceFill([
                'invoice_date' => $visitDate->toDateString(),
                'created_at' => $visitDate->copy()->setTime(13, 0),
                'updated_at' => $visitDate->copy()->setTime(13, 0),
                'notes' => self::MARK.' opd invoice',
            ])->saveQuietly();
        }

        // IPD invoices for active + discharged admissions.
        foreach (Admission::orderBy('id')->get() as $admission) {
            if (BillingInvoice::where('admission_id', $admission->id)->exists()) {
                continue;
            }
            $invoice = $billing->createInvoice($admission->patient, $admission, null, $cashier);
            if ((int) $invoice->total_paisa <= 0) {
                continue;
            }
            $balance = $invoice->fresh()->balancePaisa();
            if ($balance <= 0 || $invoice->payments()->exists()) {
                continue;
            }
            if ($admission->isActive()) {
                // Partial payment against the running bill.
                $billing->recordPayment($invoice, min(2000000, intdiv($balance, 2)), 'cash', $cashier);
            } else {
                // Discharged: mostly settled, one left with baqaya.
                $pay = $admission->id % 3 === 0 ? intdiv($balance * 3, 5) : $balance;
                $billing->recordPayment($invoice, $pay, 'card', $cashier, $admission->discharged_at?->toDateString(), 'DEMO-IPD-'.$admission->id);
                $invoice->forceFill([
                    'invoice_date' => $admission->discharged_at?->toDateString() ?? now()->toDateString(),
                    'notes' => self::MARK.' ipd invoice',
                ])->saveQuietly();
            }
        }

        // Aging buckets: older unpaid/partial invoices at 20/45/75/100 days.
        $agingPlan = [
            [52, 20, 'Day-care observation and medicines', 1450000, 500000],
            [54, 45, 'Minor procedure — wound care', 1875000, 0],
            [56, 75, 'Emergency treatment and investigations', 2640000, 1000000],
            [58, 100, 'Ward stay — balance from previous admission', 3200000, 0],
        ];
        foreach ($agingPlan as [$pIdx, $daysAgo, $description, $amount, $paid]) {
            $patient = Patient::orderBy('id')->skip($pIdx)->first();
            if (! $patient) {
                continue;
            }
            $marker = self::MARK.' aging '.$daysAgo.'d';
            if (BillingInvoice::where('patient_id', $patient->id)->where('notes', $marker)->exists()) {
                continue;
            }
            $invoice = $billing->createInvoice($patient, null, null, $cashier);
            if (! $invoice->isEditable()) {
                continue;
            }
            $billing->addManualCharge($invoice, $description, 1, $amount, null, $cashier);
            if ($paid > 0) {
                $billing->recordPayment($invoice->fresh(), $paid, 'cash', $cashier, now()->subDays($daysAgo - 2)->toDateString());
            }
            $invoice->forceFill([
                'invoice_date' => now()->subDays($daysAgo)->toDateString(),
                'created_at' => now()->subDays($daysAgo)->setTime(12, 0),
                'updated_at' => now()->subDays($daysAgo)->setTime(12, 0),
                'notes' => $marker,
            ])->saveQuietly();
        }

        // Cashier-level discount (4% — within limit, applies directly).
        $discountPatient = Patient::orderBy('id')->skip(15)->first();
        if ($discountPatient && ! BillingInvoice::where('patient_id', $discountPatient->id)->where('notes', self::MARK.' discount')->exists()) {
            $invoice = $billing->createInvoice($discountPatient, null, null, $cashier);
            if ($invoice->isEditable()) {
                $billing->addManualCharge($invoice, 'Physiotherapy sessions (5)', 5, 250000, null, $cashier);
                $billing->applyDiscount($invoice->fresh(), 4, 'Regular patient — cashier discount (demo)', $cashier);
                $billing->recordPayment($invoice->fresh(), $invoice->fresh()->balancePaisa(), 'cash', $cashier);
                $invoice->forceFill(['notes' => self::MARK.' discount'])->saveQuietly();
            }
        }

        // Void example (duplicate invoice created in error).
        $voidPatient = Patient::orderBy('id')->skip(17)->first();
        if ($voidPatient && ! BillingInvoice::where('patient_id', $voidPatient->id)->where('notes', self::MARK.' void')->exists()) {
            $invoice = $billing->createInvoice($voidPatient, null, null, $cashier);
            if ($invoice->isEditable()) {
                $billing->addManualCharge($invoice, 'Duplicate OPD charge (entered twice)', 1, 150000, null, $cashier);
                $billing->voidInvoice($invoice->fresh(), 'Duplicate invoice created in error — voided (demo)', $cashier);
                $invoice->forceFill(['notes' => self::MARK.' void'])->saveQuietly();
            }
        }

        // Refund example (overcharged dressing, difference returned).
        $refundPatient = Patient::orderBy('id')->skip(19)->first();
        if ($refundPatient && ! BillingInvoice::where('patient_id', $refundPatient->id)->where('notes', self::MARK.' refund')->exists()) {
            $invoice = $billing->createInvoice($refundPatient, null, null, $cashier);
            if ($invoice->isEditable()) {
                $billing->addManualCharge($invoice, 'Dressing and minor procedure', 1, 850000, null, $cashier);
                $billing->recordPayment($invoice->fresh(), $invoice->fresh()->balancePaisa(), 'cash', $cashier);
                $billing->recordRefund($invoice->fresh(), 200000, 'cash', 'Dressing charged twice — difference refunded (demo)', $cashier);
                $invoice->forceFill(['notes' => self::MARK.' refund'])->saveQuietly();
            }
        }

        Auth::logout();
    }

    // ------------------------------------------------------------------
    // 17. Insurance — more policies + paid / rejected / draft claims
    // ------------------------------------------------------------------

    private function seedInsurance(): void
    {
        $admin = $this->admin();
        $accountant = $this->user('accountant@hospital.local') ?? $admin;
        if (! $admin) {
            return;
        }
        $billing = app(BillingService::class);
        $insurance = app(InsuranceService::class);

        $jubilee = InsuranceCompany::firstOrCreate(['name' => 'Jubilee Health'], [
            'contact_person' => 'Panel Desk', 'phone' => '111-111-554', 'email' => 'claims@jubileehealth.example', 'is_active' => true,
        ]);
        $stateLife = InsuranceCompany::where('name', 'State Life')->first();
        $efu = InsuranceCompany::where('name', 'EFU Health')->first();

        $policyFor = function (int $pIdx, ?InsuranceCompany $company, string $number, ?int $percent, ?int $limitPaisa, int $expiryDays) use ($admin) {
            $patient = Patient::orderBy('id')->skip($pIdx)->first();
            if (! $patient || ! $company) {
                return null;
            }

            return PatientPolicy::firstOrCreate(
                ['policy_number' => $number],
                [
                    'patient_id' => $patient->id, 'insurance_company_id' => $company->id,
                    'coverage_percent' => $percent, 'coverage_limit_paisa' => $limitPaisa,
                    'start_date' => now()->subMonths(8)->toDateString(),
                    'expiry_date' => now()->addDays($expiryDays)->toDateString(),
                    'status' => 'active', // expired policies keep status active; expiry_date drives alerts
                    'created_by' => $admin->id,
                ]
            );
        };

        $paidPolicy = $policyFor(21, $jubilee, 'JUB-552310', 80, null, 180);
        $rejectedPolicy = $policyFor(23, $stateLife, 'POL-771204', 70, null, 240);
        $draftPolicy = $policyFor(25, $efu, 'EFU-309871', null, 20000000, 150);
        $policyFor(27, $jubilee, 'JUB-110045', 60, null, -20); // expired policy (alert demo)
        $policyFor(29, $stateLife, 'POL-663318', 90, null, 300);

        $makeClaimInvoice = function (PatientPolicy $policy, string $description, int $amount, string $marker) use ($billing, $admin) {
            if (BillingInvoice::where('patient_id', $policy->patient_id)->where('notes', $marker)->exists()) {
                return BillingInvoice::where('patient_id', $policy->patient_id)->where('notes', $marker)->first();
            }
            $invoice = $billing->createInvoice($policy->patient, null, null, $admin);
            if ($invoice->isEditable() && (int) $invoice->total_paisa <= 0) {
                $billing->addManualCharge($invoice, $description, 1, $amount, null, $admin);
            }
            $invoice->forceFill(['notes' => $marker])->saveQuietly();

            return $invoice->fresh();
        };

        // Paid claim: approved then company payment received (baqaya reduced).
        if ($paidPolicy) {
            $invoice = $makeClaimInvoice($paidPolicy, 'Surgery package — hernia repair (demo)', 4500000, self::MARK.' claim paid');
            if ($invoice && ! $invoice->insuranceClaimActive()->exists() && (int) $invoice->total_paisa > 0) {
                $claimed = $paidPolicy->eligiblePaisa((int) $invoice->total_paisa);
                $claim = $insurance->createClaim($invoice, $paidPolicy, $claimed, $accountant);
                $insurance->submit($claim, $accountant);
                $insurance->approve($claim, $claimed, $admin);
                $insurance->recordPayment($claim->fresh(), min($claimed, $invoice->fresh()->balancePaisa()), $accountant, now()->subDays(2)->toDateString(), 'JUB-PAY-8841', 'pro-demo-claim-paid');
                $claim->forceFill([
                    'submitted_at' => now()->subDays(9), 'decided_at' => now()->subDays(5), 'paid_at' => now()->subDays(2),
                ])->saveQuietly();
            }
        }

        // Rejected claim.
        if ($rejectedPolicy) {
            $invoice = $makeClaimInvoice($rejectedPolicy, 'Day-care procedure (demo)', 1200000, self::MARK.' claim rejected');
            if ($invoice && ! $invoice->insuranceClaims()->exists() && (int) $invoice->total_paisa > 0) {
                $claimed = $rejectedPolicy->eligiblePaisa((int) $invoice->total_paisa);
                $claim = $insurance->createClaim($invoice, $rejectedPolicy, $claimed, $accountant);
                $insurance->submit($claim, $accountant);
                $insurance->reject($claim, 'Procedure not covered under this policy plan (demo)', $admin);
                $claim->forceFill(['submitted_at' => now()->subDays(6), 'decided_at' => now()->subDays(3)])->saveQuietly();
            }
        }

        // Draft claim (not yet submitted).
        if ($draftPolicy) {
            $invoice = $makeClaimInvoice($draftPolicy, 'Ward stay and investigations (demo)', 2100000, self::MARK.' claim draft');
            if ($invoice && ! $invoice->insuranceClaimActive()->exists() && (int) $invoice->total_paisa > 0) {
                $claimed = $draftPolicy->eligiblePaisa((int) $invoice->total_paisa);
                $insurance->createClaim($invoice, $draftPolicy, $claimed, $accountant, 'Documents being compiled (demo)');
            }
        }
    }

    // ------------------------------------------------------------------
    // 18. Ambulance — past-week trips, waived charges, fuel/maintenance
    // ------------------------------------------------------------------

    private function seedAmbulance(): void
    {
        $ambUser = $this->user('ambulance-staff@hospital.local') ?? $this->admin();
        if (! $ambUser) {
            return;
        }
        // Skip only when the full set landed; a partial earlier run (e.g. a
        // dispatch rejected mid-way) must be able to finish the section.
        if (AmbulanceTrip::where('caller_name', self::MARK)->where('status', 'completed')->count() >= 6) {
            return;
        }
        AmbulanceTrip::where('caller_name', self::MARK)->where('status', 'requested')->delete();
        $service = app(AmbulanceService::class);
        $amb1 = Ambulance::where('code', 'AMB-01')->first();
        $amb2 = Ambulance::where('code', 'AMB-02')->first();
        $amb3 = Ambulance::where('code', 'AMB-03')->first();
        $driver1 = HrEmployee::where('name', 'Muhammad Aslam')->first();
        $driver2 = HrEmployee::where('name', 'Shahid Mehmood')->first();
        $paramedic = HrEmployee::where('name', 'Hina Tariq')->first();
        // DemoSeeder leaves driver2 (Shahid Mehmood) on a live AMB-02 trip,
        // so AMB-03 work uses a third driver to respect the one-trip guard.
        $driver3 = HrEmployee::firstOrCreate(['name' => 'Tariq Aziz'], ['designation' => 'Ambulance Driver', 'department_text' => 'Ambulance', 'joining_date' => now()->subMonths(8)->toDateString(), 'basic_salary_paisa' => 5800000, 'is_active' => true]);
        if (! $amb1 || ! $amb3) {
            return;
        }

        $completedTrip = function (?Patient $patient, Ambulance $ambulance, ?HrEmployee $driver, Carbon $callAt, string $pickup, string $condition, float $km, bool $waive = false) use ($service, $ambUser, $paramedic) {
            $trip = $service->requestTrip([
                'patient_id' => $patient?->id, 'source' => 'direct_call',
                'caller_name' => self::MARK, 'caller_phone' => '0300-5550123',
                'pickup_location' => $pickup, 'condition' => $condition, 'call_at' => $callAt,
            ], $ambUser);
            $service->dispatch($trip, $ambulance->id, $driver?->id, $paramedic?->id, $ambUser, $callAt->copy()->addMinutes(3));
            $service->progress($trip, 'en_route', $ambUser, $callAt->copy()->addMinutes(5));
            $service->progress($trip, 'picked_up', $ambUser, $callAt->copy()->addMinutes(18));
            $service->progress($trip, 'arrived', $ambUser, $callAt->copy()->addMinutes(38));
            $service->progress($trip, 'completed', $ambUser, $callAt->copy()->addMinutes(42), $km);
            if ($waive) {
                $service->waiveCharge($trip->fresh(), 'Zakat-eligible patient — charge waived by administration (demo)', $ambUser);
            }

            return $trip;
        };

        $patientAt = fn (int $i) => Patient::orderBy('id')->skip($i)->first();

        $completedTrip($patientAt(40), $amb1, $driver1, now()->subDays(1)->setTime(22, 10), 'Johar Town, Block H', 'High fever, weak', 6.5);
        $completedTrip($patientAt(42), $amb3, $driver3, now()->subDays(2)->setTime(14, 30), 'DHA Phase 5, Sector C', 'Fracture — road accident', 11.0);
        $completedTrip($patientAt(44), $amb1, $driver1, now()->subDays(3)->setTime(8, 45), 'Model Town, Block K', 'Chest pain', 7.2);
        $completedTrip($patientAt(46), $amb3, $driver3, now()->subDays(4)->setTime(19, 20), 'Wapda Town, Phase 1', 'Breathing difficulty', 9.8, true);
        $completedTrip($patientAt(48), $amb1, $driver1, now()->subDays(5)->setTime(11, 5), 'Cantt, Saddar Bazaar', 'Transfer for dialysis', 5.4);
        $completedTrip($patientAt(50), $amb3, $driver3, now()->subDays(6)->setTime(16, 40), 'Iqbal Town, Main Boulevard', 'Stroke symptoms', 8.9, true);

        // One more active trip right now (AMB-03, picked up).
        $active = $service->requestTrip([
            'source' => 'er', 'caller_name' => self::MARK, 'caller_phone' => '0321-5550145',
            'pickup_location' => 'Ferozepur Road, near Ichhra', 'condition' => 'Road accident — leg injury',
            'call_at' => now()->subMinutes(22),
        ], $ambUser);
        $service->dispatch($active, $amb3->id, $driver3->id, $paramedic?->id, $ambUser, now()->subMinutes(19));
        $service->progress($active, 'en_route', $ambUser, now()->subMinutes(16));
        $service->progress($active, 'picked_up', $ambUser, now()->subMinutes(4));

        // Fuel + completed maintenance history.
        foreach ([[$amb1, 2, 30.0, 840000, 48450], [$amb3, 1, 26.5, 742000, 22180], [$amb1, 5, 34.0, 952000, 47900]] as [$amb, $daysAgo, $litres, $cost, $odo]) {
            AmbulanceFuelLog::firstOrCreate(
                ['ambulance_id' => $amb->id, 'fuel_date' => now()->subDays($daysAgo)->toDateString(), 'odometer_km' => $odo],
                ['litres' => $litres, 'cost_paisa' => $cost, 'created_by' => $ambUser->id]
            );
        }
        // AMB-02 carries DemoSeeder's live trip, so the maintenance history
        // goes on AMB-04 (idle) — the service rightly blocks the busy one.
        $amb4 = Ambulance::where('code', 'AMB-04')->first();
        if ($amb4 && ! $amb4->maintenances()->where('description', 'like', '%Brake pads%')->exists()) {
            $record = $service->startMaintenance($amb4, [
                'description' => 'Brake pads and general service',
                'from_date' => now()->subDays(8)->toDateString(),
                'expected_back_date' => now()->subDays(6)->toDateString(),
                'cost_paisa' => 950000,
            ], $ambUser);
            $service->markFit($record, $ambUser);
        }
    }

    // ------------------------------------------------------------------
    // 19. HR — ~28 employees, attendance, leave, payroll, advances
    // ------------------------------------------------------------------

    private function seedHrAndPayroll(): void
    {
        $hrUser = $this->user('hr-manager@hospital.local');
        if (! $hrUser) {
            return;
        }
        $hr = app(HrService::class);
        $payroll = app(PayrollService::class);

        $shifts = [];
        foreach ([['Morning', '08:00', '16:00'], ['Evening', '16:00', '00:00'], ['Night', '00:00', '08:00'], ['General', '09:00', '17:00']] as [$name, $start, $end]) {
            $shifts[$name] = HrShift::firstOrCreate(['name' => $name], ['start_time' => $start, 'end_time' => $end, 'is_active' => true]);
        }

        // [name, designation, department text, basic Rs, shift, linked user email|null, doctor name|null]
        $staff = [
            ['Dr. Salman Khalid', 'Consultant', 'Neurology', 190000, 'Morning', null, 'Dr. Salman Khalid'],
            ['Dr. Nadia Aslam', 'Consultant Surgeon', 'Surgery', 185000, 'Morning', null, 'Dr. Nadia Aslam'],
            ['Dr. Bilal Hussain', 'Medical Officer', 'General Medicine', 140000, 'Morning', null, 'Dr. Bilal Hussain'],
            ['Dr. Fatima Khan', 'Consultant', 'Gynecology', 175000, 'Morning', null, 'Dr. Fatima Khan'],
            ['Nurse Maryam Asif', 'Senior Staff Nurse', 'Nursing', 72000, 'Morning', 'nurse@hospital.local', null],
            ['Nurse Iqra Bibi', 'Staff Nurse', 'Nursing', 64000, 'Evening', null, null],
            ['Nurse Zainab Tariq', 'Staff Nurse', 'Nursing', 64000, 'Night', null, null],
            ['Nurse Hira Shahid', 'Staff Nurse', 'ICU', 68000, 'Night', null, null],
            ['Nurse Amna Khalid', 'Staff Nurse', 'Maternity', 65000, 'Morning', null, null],
            ['Nurse Sadia Rani', 'Staff Nurse', 'Emergency', 66000, 'Evening', null, null],
            ['Receptionist Ahmed Raza', 'Front Desk Officer', 'Reception', 52000, 'Morning', 'receptionist@hospital.local', null],
            ['Receptionist Mahnoor Fatima', 'Front Desk Officer', 'Reception', 50000, 'Evening', null, null],
            ['Pharmacist Usman Ghani', 'Pharmacist', 'Pharmacy', 85000, 'Morning', 'pharmacist@hospital.local', null],
            ['Pharmacy Assistant Bilal Ahmed', 'Pharmacy Assistant', 'Pharmacy', 45000, 'Evening', null, null],
            ['Lab Technologist Sana Iqbal', 'Lab Technologist', 'Laboratory', 62000, 'Morning', 'laboratory-technician@hospital.local', null],
            ['Lab Technician Hassan Ali', 'Lab Technician', 'Laboratory', 55000, 'Evening', null, null],
            ['Radiographer Kamran Shah', 'Radiographer', 'Radiology', 60000, 'Morning', 'radiology-technician@hospital.local', null],
            ['Accountant Ayesha Malik', 'Accountant', 'Accounts', 90000, 'General', 'accountant@hospital.local', null],
            ['Cashier Muhammad Talha', 'Cashier', 'Accounts', 56000, 'Morning', 'cashier@hospital.local', null],
            ['HR Officer Rabia Anwar', 'HR Officer', 'Human Resources', 75000, 'General', 'hr-manager@hospital.local', null],
            ['Ward Manager Imran Sheikh', 'Ward Manager', 'Wards', 80000, 'Morning', 'ward-manager@hospital.local', null],
            ['OT Technician Faisal Mahmood', 'OT Technician', 'Operation Theatre', 58000, 'Morning', null, null],
            ['Ward Boy Adnan Ali', 'Ward Boy', 'Wards', 42000, 'Morning', null, null],
            ['Ward Boy Rizwan Ahmed', 'Ward Boy', 'Wards', 42000, 'Night', null, null],
            ['Security Guard Noman Tariq', 'Security Guard', 'Security', 45000, 'Night', 'security-staff@hospital.local', null],
            ['Ambulance Driver Waqas Ali', 'Ambulance Driver', 'Ambulance', 60000, 'Night', null, null],
            ['Paramedic Sana Tariq', 'Paramedic', 'Ambulance', 70000, 'Evening', null, null],
            ['Store Keeper Danish Raza', 'Store Keeper', 'Inventory', 54000, 'General', 'inventory-manager@hospital.local', null],
        ];

        $employees = [];
        foreach ($staff as $i => [$name, $designation, $dept, $basicRs, $shiftName, $email, $doctorName]) {
            $doctor = $doctorName ? $this->doctorByName($doctorName) : null;
            $employees[] = HrEmployee::firstOrCreate(
                ['name' => $name],
                [
                    'user_id' => $email ? $this->user($email)?->id : $doctor?->user_id,
                    'doctor_id' => $doctor?->id,
                    'department_id' => $doctor?->department_id,
                    'department_text' => $dept,
                    'designation' => $designation,
                    'cnic' => sprintf('35202-%07d-%d', 6000000 + $i * 173, $i % 10),
                    'joining_date' => now()->subMonths(3 + ($i % 14))->toDateString(),
                    'shift_id' => $shifts[$shiftName]->id,
                    'basic_salary_paisa' => $basicRs * 100,
                    'house_allowance_paisa' => 1500000,
                    'medical_allowance_paisa' => 500000,
                    'transport_allowance_paisa' => 300000,
                    'bank_name' => 'Meezan Bank',
                    'bank_account_title' => $name,
                    'bank_account_number' => '0100'.str_pad((string) (100000 + $i * 37), 10, '0', STR_PAD_LEFT),
                    'phone' => sprintf('03%02d-%07d', 11 + ($i % 30), 4000000 + $i * 733),
                    'is_active' => true,
                    'created_by' => $hrUser->id,
                ]
            );
        }
        $allEmployees = HrEmployee::orderBy('id')->get();

        // Attendance: last month (full) + current month to date.
        $markMonth = function (Carbon $monthStart, Carbon $monthEnd) use ($hr, $hrUser, $allEmployees) {
            for ($date = $monthStart->copy(); $date->lte($monthEnd); $date->addDay()) {
                if (\App\Models\HrAttendance::whereDate('date', $date->toDateString())->count() >= $allEmployees->count()) {
                    continue;
                }
                $rows = [];
                foreach ($allEmployees as $idx => $employee) {
                    $roll = ($idx * 3 + $date->day * 7) % 23;
                    $status = $roll === 0 ? 'absent' : ($roll === 5 ? 'late' : ($roll === 11 ? 'half_day' : 'present'));
                    $rows[$employee->id] = ['status' => $status, 'in_time' => $status === 'late' ? '08:40' : '07:58'];
                }
                $hr->markAttendance($date->toDateString(), $rows, $hrUser);
            }
        };
        $lastMonth = now()->subMonthNoOverflow();
        $markMonth($lastMonth->copy()->startOfMonth(), $lastMonth->copy()->endOfMonth());
        $markMonth(now()->copy()->startOfMonth(), now()->copy()->startOfDay());

        // Leave requests: approved (past), approved (upcoming), pending, rejected.
        $leavePlan = [
            ['Nurse Iqra Bibi', 'casual', now()->subDays(12), now()->subDays(11), 'Family function (demo)', 'approved'],
            ['Pharmacy Assistant Bilal Ahmed', 'sick', now()->addDays(4), now()->addDays(5), 'Medical rest advised (demo)', 'approved'],
            ['Lab Technician Hassan Ali', 'annual', now()->addDays(15), now()->addDays(19), 'Annual leave — hometown visit (demo)', 'pending'],
            ['Ward Boy Adnan Ali', 'casual', now()->addDays(2), now()->addDays(2), 'Personal work (demo)', 'pending'],
            ['Receptionist Mahnoor Fatima', 'casual', now()->subDays(3), now()->subDays(3), 'Personal work (demo)', 'rejected'],
        ];
        foreach ($leavePlan as [$name, $type, $from, $to, $reason, $decision]) {
            $employee = HrEmployee::where('name', $name)->first();
            if (! $employee) {
                continue;
            }
            $existing = HrLeaveRequest::where('employee_id', $employee->id)
                ->whereDate('from_date', $from->toDateString())->first();
            if ($existing) {
                continue;
            }
            try {
                $leave = $hr->requestLeave($employee, $type, $from->toDateString(), $to->toDateString(), $reason, $hrUser);
                if ($decision === 'approved') {
                    $hr->approveLeave($leave, $hrUser, 'Approved (demo)');
                } elseif ($decision === 'rejected') {
                    $hr->rejectLeave($leave, $hrUser, 'Front desk short-staffed that day (demo)');
                }
            } catch (\Throwable) {
            }
        }

        // Salary advances: one deducted last month, one for this month.
        $advanceEmployee = HrEmployee::where('name', 'Nurse Maryam Asif')->first();
        if ($advanceEmployee && ! $advanceEmployee->advances()->exists()) {
            $payroll->recordAdvance($advanceEmployee, 1500000, $lastMonth->copy()->day(10)->toDateString(), (int) $lastMonth->year, (int) $lastMonth->month, 'bank', 'Advance against salary (demo)', $hrUser);
        }
        $advanceEmployee2 = HrEmployee::where('name', 'Cashier Muhammad Talha')->first();
        if ($advanceEmployee2 && ! $advanceEmployee2->advances()->exists()) {
            $payroll->recordAdvance($advanceEmployee2, 1000000, now()->subDays(3)->toDateString(), (int) now()->year, (int) now()->month, 'cash', 'Advance against salary (demo)', $hrUser);
        }

        // Last month payroll: generate → finalize → pay a few payslips.
        $lastPayroll = HrPayroll::where('year', $lastMonth->year)->where('month', $lastMonth->month)->first();
        if (! $lastPayroll || ! $lastPayroll->isFinalized()) {
            $lastPayroll = $payroll->generate((int) $lastMonth->year, (int) $lastMonth->month, $hrUser);
            $payroll->finalize($lastPayroll, $hrUser);
        }
        $paidCount = $lastPayroll->payslips()->whereNotNull('paid_at')->count();
        if ($paidCount === 0) {
            foreach ($lastPayroll->payslips()->orderBy('id')->take(4)->get() as $payslip) {
                $payroll->payPayslip($payslip, 'bank', $hrUser, now()->subDays(2)->toDateString());
            }
        }

        // Current month draft refreshed with the full staff list.
        $currentPayroll = HrPayroll::where('year', now()->year)->where('month', now()->month)->first();
        if (! $currentPayroll) {
            $payroll->generate((int) now()->year, (int) now()->month, $hrUser);
        } elseif (! $currentPayroll->isFinalized() && $currentPayroll->payslips()->count() < $allEmployees->count()) {
            $payroll->regenerate($currentPayroll, $hrUser);
        }
    }

    // ------------------------------------------------------------------
    // 20. General inventory — suppliers, items, POs, GRNs, issues
    // ------------------------------------------------------------------

    private function seedInventory(): void
    {
        $invUser = $this->user('inventory-manager@hospital.local');
        $admin = $this->admin();
        if (! $invUser || ! $admin) {
            return;
        }
        $inventory = app(InventoryService::class);
        $mainStore = InvStore::where('name', 'Main Store')->first();
        if (! $mainStore) {
            return;
        }

        $suppliers = [];
        foreach ([
            ['Surgicals Pakistan', 'Ahmed Raza', '0300-2223344', 'Lahore'],
            ['MedEquip Traders', 'Fatima Noor', '0321-5556677', 'Karachi'],
            ['PharmaDist PK', 'Usman Tariq', '0333-7778899', 'Lahore'],
            ['CleanCare Supplies', 'Bilal Hussain', '0345-9990011', 'Faisalabad'],
        ] as [$name, $person, $phone, $city]) {
            $suppliers[$name] = InvSupplier::firstOrCreate(['name' => $name], [
                'contact_person' => $person, 'phone' => $phone, 'address' => $city.', Pakistan', 'is_active' => true,
            ]);
        }

        // code, name, category, unit, reorder level, opening qty, rate Rs
        $items = [];
        foreach ([
            ['IV-SET-01', 'IV Infusion Set', 'Surgical', 'pcs', 150, 420, 180],
            ['SYR-5ML', 'Disposable Syringe 5ml', 'Surgical', 'pcs', 500, 2400, 18],
            ['SYR-10ML', 'Disposable Syringe 10ml', 'Surgical', 'pcs', 300, 900, 25],
            ['COT-500', 'Absorbent Cotton 500g', 'Surgical', 'packs', 40, 130, 320],
            ['BND-GZ-01', 'Gauze Bandage Roll', 'Surgical', 'rolls', 80, 260, 95],
            ['MSK-3PLY', 'Surgical Face Mask (Box of 50)', 'Surgical', 'boxes', 30, 85, 450],
            ['GLV-EXM-M', 'Examination Gloves (M)', 'Surgical', 'boxes', 25, 60, 650],
            ['CATH-16F', 'Foley Catheter 16F', 'Surgical', 'pcs', 40, 95, 210],
            ['O2-MASK', 'Oxygen Mask (Adult)', 'Surgical', 'pcs', 30, 70, 160],
            ['DIS-1L', 'Surface Disinfectant 1L', 'Cleaning', 'bottles', 20, 45, 380],
            ['ST-TONER', 'Printer Toner (HP 85A)', 'Stationery', 'pcs', 4, 9, 4500],
            ['ST-RECPT', 'Receipt Paper Rolls', 'Stationery', 'rolls', 15, 40, 120],
        ] as [$code, $name, $category, $unit, $reorder, $opening, $rateRs]) {
            $item = InvItem::firstOrCreate(['code' => $code], [
                'name' => $name, 'category' => $category, 'unit' => $unit,
                'reorder_level' => $reorder, 'is_active' => true,
            ]);
            $items[$code] = $item;
            if ($item->totalQuantity() === 0) {
                $inventory->openingStock($item, $mainStore->id, $opening, $rateRs * 100, 'Demo opening count', $invUser);
            }
        }

        $makePo = function (InvSupplier $supplier, array $lines, string $stage, string $marker, int $daysAgo = 0, ?array $receiveLines = null) use ($inventory, $invUser, $admin, $mainStore) {
            $po = InvPurchaseOrder::where('supplier_id', $supplier->id)->where('notes', $marker)->first();
            if ($po) {
                return $po;
            }
            $po = InvPurchaseOrder::create([
                'supplier_id' => $supplier->id, 'status' => 'draft',
                'order_date' => now()->subDays($daysAgo)->toDateString(),
                'expected_date' => now()->subDays($daysAgo)->addDays(3)->toDateString(),
                'created_by' => $invUser->id, 'notes' => $marker,
            ]);
            foreach ($lines as [$item, $qty, $rateRs]) {
                $po->items()->create(['item_id' => $item->id, 'quantity' => $qty, 'rate_paisa' => $rateRs * 100]);
            }
            $po->recalculateTotal();
            if ($stage === 'draft') {
                return $po;
            }
            $inventory->submitPo($po, $invUser);
            if ($stage === 'submitted') {
                return $po->fresh();
            }
            $inventory->approvePo($po->fresh(), $admin);
            if ($receiveLines) {
                $grnLines = [];
                foreach ($po->fresh()->items as $poItem) {
                    if (isset($receiveLines[$poItem->item_id])) {
                        $grnLines[$poItem->id] = $receiveLines[$poItem->item_id];
                    }
                }
                $inventory->receiveGoods($po->fresh(), $mainStore->id, $grnLines, $invUser, [
                    'received_date' => now()->subDays(max(0, $daysAgo - 2))->toDateString(),
                    'vendor_bill_number' => 'VB-'.strtoupper(Str::random(6)),
                    'method' => 'bank',
                ]);
            }

            return $po->fresh();
        };

        // PO-1: fully received. PO-2: partially received. PO-3: awaiting
        // approval. PO-4: draft.
        $makePo($suppliers['Surgicals Pakistan'], [
            [$items['SYR-5ML'], 2000, 17], [$items['IV-SET-01'], 300, 175], [$items['COT-500'], 100, 310],
        ], 'received', self::MARK.' PO surgicals', 10, [
            $items['SYR-5ML']->id => 2000, $items['IV-SET-01']->id => 300, $items['COT-500']->id => 100,
        ]);
        $makePo($suppliers['MedEquip Traders'], [
            [$items['MSK-3PLY'], 60, 440], [$items['GLV-EXM-M'], 50, 640], [$items['O2-MASK'], 80, 155],
        ], 'received', self::MARK.' PO medequip', 6, [
            $items['MSK-3PLY']->id => 60, $items['GLV-EXM-M']->id => 30,
        ]);
        $makePo($suppliers['CleanCare Supplies'], [
            [$items['DIS-1L'], 40, 370], [$items['ST-RECPT'], 30, 115],
        ], 'submitted', self::MARK.' PO cleancare', 1);
        $makePo($suppliers['PharmaDist PK'], [
            [$items['BND-GZ-01'], 200, 92], [$items['CATH-16F'], 60, 205],
        ], 'draft', self::MARK.' PO pharmadist', 0);

        // Issues to wards / OT / ER (guarded by notes marker).
        $issuePlan = [
            ['ward', 'Medical Ward A', ['SYR-5ML' => 200, 'IV-SET-01' => 40, 'COT-500' => 10], 3],
            ['ot', 'OT-1', ['MSK-3PLY' => 5, 'GLV-EXM-M' => 8, 'BND-GZ-01' => 20], 2],
            ['er', 'Emergency', ['O2-MASK' => 15, 'SYR-10ML' => 100, 'CATH-16F' => 10], 1],
            ['ward', 'ICU', ['IV-SET-01' => 25, 'SYR-5ML' => 150], 0],
        ];
        foreach ($issuePlan as [$toType, $toName, $lines, $daysAgo]) {
            $marker = self::MARK.' issue '.$toName;
            if (\App\Models\InvStockIssue::where('notes', $marker)->exists()) {
                continue;
            }
            $issueLines = [];
            foreach ($lines as $code => $qty) {
                $issueLines[$items[$code]->id] = $qty;
            }
            try {
                $inventory->issueStock($mainStore->id, $toType, $toName, null, $issueLines, $invUser, $marker, now()->subDays($daysAgo)->toDateString());
            } catch (\Throwable) {
            }
        }

        // One return from OT (unused masks back to store).
        $otIssue = \App\Models\InvStockIssue::where('notes', self::MARK.' issue OT-1')->first();
        if ($otIssue) {
            $maskLine = $otIssue->items()->where('item_id', $items['MSK-3PLY']->id)->first();
            if ($maskLine && (int) $maskLine->returned_quantity === 0) {
                try {
                    $inventory->returnStock($maskLine->id, 2, $invUser, 'Unused — returned from OT (demo)');
                } catch (\Throwable) {
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // 21. Accounts — expenses, opening balances, yesterday's closing
    // ------------------------------------------------------------------

    private function seedAccounts(): void
    {
        $cashier = $this->cashier();
        $accountant = $this->user('accountant@hospital.local');
        if (! $cashier || ! $accountant) {
            return;
        }
        $accounts = app(AccountsService::class);

        // Opening floats for the last few days.
        foreach ([3, 2, 1] as $daysAgo) {
            $date = now()->subDays($daysAgo)->toDateString();
            if (! \App\Models\BillingOpeningBalance::where('cashier_id', $cashier->id)->whereDate('balance_date', $date)->exists()) {
                $accounts->setOpeningBalance($cashier, $date, 1000000, $cashier, 'Demo opening float');
            }
        }

        $expensePlan = [
            ['Utilities', 'Generator diesel 60L', 1680000, 4, 'cash'],
            ['Utilities', 'LESCO electricity bill', 2450000, 6, 'bank'],
            ['Medical Supplies', 'Lab reagents — CBC + LFT kits', 920000, 3, 'bank'],
            ['Maintenance', 'AC servicing — OPD block', 450000, 5, 'cash'],
            ['Maintenance', 'Lift annual maintenance', 1200000, 9, 'bank'],
            ['Office', 'Stationery and printing', 235000, 2, 'cash'],
            ['Rent', 'Monthly building rent', 15000000, 12, 'bank'],
            ['Utilities', 'PTCL internet + phone', 185000, 7, 'bank'],
            ['Medical Supplies', 'Oxygen cylinders refill', 380000, 1, 'cash'],
            ['Office', 'Staff tea and refreshments', 96000, 1, 'cash'],
        ];
        foreach ($expensePlan as [$category, $description, $amount, $daysAgo, $method]) {
            if (\App\Models\BillingExpense::where('description', $description)->exists()) {
                continue;
            }
            try {
                $accounts->recordExpense([
                    'category' => $category, 'description' => $description, 'amount_paisa' => $amount,
                    'paid_by' => $cashier->id, 'expense_date' => now()->subDays($daysAgo)->toDateString(),
                    'method' => $method,
                ], $accountant);
            } catch (\Throwable) {
            }
        }

        // Yesterday's daily closing (small counted difference with reason).
        $yesterday = now()->subDay()->toDateString();
        if (! BillingDayClosing::where('cashier_id', $cashier->id)->whereDate('closing_date', $yesterday)->exists()) {
            $summary = $accounts->cashSummary($cashier->id, $yesterday);
            $expected = (int) ($summary['expected_paisa'] ?? 0);
            try {
                $accounts->closeDay(
                    $cashier,
                    $yesterday,
                    max(0, $expected - 50000),
                    (int) ($summary['opening_paisa'] ?? 1000000),
                    'Rs 500 short — small change difference, recounted with accountant (demo)',
                    $accountant
                );
            } catch (\Throwable) {
            }
        }
    }

    // ------------------------------------------------------------------
    // 22. Portal extras — preferences + second portal patient readiness
    // ------------------------------------------------------------------

    private function seedPortalExtras(): void
    {
        $portalPatient = Patient::orderBy('id')->first();
        $secondPatient = Patient::orderBy('id')->skip(1)->first();

        foreach ([$portalPatient, $secondPatient] as $patient) {
            if ($patient) {
                NotificationPreference::forPatient($patient);
            }
        }

        // Portal patient: tomorrow's appointment (visible in portal).
        $doctor = $this->doctorByName('Dr. Ahmed Raza');
        if ($portalPatient && $doctor && ! Appointment::where('patient_id', $portalPatient->id)->where('notes', self::MARK.' portal appointment')->exists()) {
            $slot = collect(app(SlotService::class)->slotsFor($doctor, now()->addDay()))
                ->firstWhere('available', true);
            if ($slot) {
                $this->appointmentFor($doctor, now()->addDay(), $slot['start'], $portalPatient, [
                        'department_id' => $doctor->department_id, 'slot_end' => $slot['end'],
                        'type' => 'follow_up', 'fee' => $doctor->consultation_fee,
                        'status' => 'confirmed', 'notes' => self::MARK.' portal appointment',
                        'created_by' => $this->receptionist()?->id,
                    ]);
            }
        }

        // Second portal patient: upcoming appointment + a bill with balance.
        // (Her CBC result is entered but unverified from DemoSeeder, so the
        // portal correctly shows "Not Yet Visible".)
        $gynae = $this->doctorByName('Dr. Fatima Khan');
        if ($secondPatient && $gynae && ! Appointment::where('patient_id', $secondPatient->id)->where('notes', self::MARK.' portal appointment 2')->exists()) {
            $slot = collect(app(SlotService::class)->slotsFor($gynae, now()->addDays(2)))
                ->firstWhere('available', true);
            if ($slot) {
                $this->appointmentFor($gynae, now()->addDays(2), $slot['start'], $secondPatient, [
                        'department_id' => $gynae->department_id, 'slot_end' => $slot['end'],
                        'type' => 'consultation', 'fee' => $gynae->consultation_fee,
                        'status' => 'scheduled', 'notes' => self::MARK.' portal appointment 2',
                        'created_by' => $this->receptionist()?->id,
                    ]);
            }
        }
    }

    // ------------------------------------------------------------------
    // 23. Notifications — real triggers across statuses + bell entries
    // ------------------------------------------------------------------

    private function seedNotifications(): void
    {
        $notify = app(NotificationService::class);
        $reception = $this->receptionist();

        // Booking confirmations for upcoming PRO-DEMO appointments.
        foreach (Appointment::where('notes', 'like', self::MARK.'%')
            ->whereDate('date', '>=', now()->toDateString())
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->orderBy('date')->take(4)->get() as $appointment) {
            $notify->appointmentBooked($appointment);
        }

        // Verified-report notifications.
        foreach (\App\Models\LabOrderItem::where('status', 'verified')->orderByDesc('id')->take(2)->get() as $item) {
            $notify->labReportReady($item);
        }
        foreach (RadiologyStudy::whereHas('report', fn ($q) => $q->where('status', 'verified'))->orderByDesc('id')->take(1)->get() as $study) {
            $notify->radiologyReportReady($study);
        }

        // Baqaya reminders for outstanding invoices.
        foreach (BillingInvoice::outstanding()->orderByDesc('id')->take(3)->get() as $invoice) {
            $notify->billDue($invoice);
        }

        // Claim paid notification.
        $paidClaim = \App\Models\InsuranceClaim::where('status', 'paid')->orderByDesc('id')->first();
        if ($paidClaim) {
            $notify->claimPaid($paidClaim);
        }

        // Discharge-ready notification.
        $discharged = Admission::where('status', 'discharged')->orderByDesc('discharged_at')->first();
        if ($discharged) {
            $notify->dischargeReady($discharged);
        }

        // Mark one WhatsApp message as sent by staff (honest status variety).
        $whatsapp = NotificationMessage::where('channel', 'whatsapp')->where('status', 'queued')->orderBy('id')->first();
        if ($whatsapp && $reception) {
            try {
                $notify->markWhatsappSent($whatsapp, $reception);
            } catch (\Throwable) {
            }
        }

        // One failed SMS log entry (gateway timeout) for the retry demo.
        $sms = NotificationMessage::where('channel', 'sms')->where('status', 'skipped')->orderBy('id')->first();
        if ($sms) {
            $sms->forceFill([
                'status' => 'failed',
                'failure_reason' => 'SMS gateway timeout — will retry (demo log)',
                'attempts' => 1,
            ])->saveQuietly();
        }

        // Dashboard bell entries.
        foreach ([
            ['warning', 'Low stock alert', 'Surgical Gloves (M) and ORS are below reorder level. Please review Pharmacy and Inventory.'],
            ['info', 'Payroll finalized', 'Last month payroll has been finalized. Payslips are ready in HR → Payroll.'],
            ['success', 'Backup completed', 'Nightly backup finished successfully. Retention: last 7 backups.'],
            ['info', 'Critical lab result', 'A critical potassium result was verified today. The ordering doctor has been notified.'],
        ] as [$type, $title, $message]) {
            AppNotification::firstOrCreate(['title' => $title], ['type' => $type, 'message' => $message]);
        }
    }

    // ------------------------------------------------------------------
    // 24. Login history + failed-login security alert example
    // ------------------------------------------------------------------

    private function seedLoginHistory(): void
    {
        if (LoginHistory::where('user_agent', self::MARK.' browser')->exists()) {
            return;
        }
        $emails = [
            'hospital-administrator@hospital.local', 'doctor@hospital.local', 'receptionist@hospital.local',
            'nurse@hospital.local', 'pharmacist@hospital.local', 'cashier@hospital.local', 'accountant@hospital.local',
        ];
        foreach ($emails as $i => $email) {
            $user = $this->user($email);
            foreach ([now()->subHours(2 + $i), now()->subDay()->setTime(8, 5 + $i), now()->subDays(2)->setTime(8, 10 + $i)] as $at) {
                $row = LoginHistory::create([
                    'user_id' => $user?->id, 'email' => $email, 'successful' => true,
                    'ip_address' => '192.168.1.'.(20 + $i), 'user_agent' => self::MARK.' browser',
                ]);
                $this->backdate($row, $at);
            }
        }

        // Five failed attempts inside 15 minutes → security alert to admins.
        for ($i = 0; $i < 5; $i++) {
            $row = LoginHistory::create([
                'user_id' => null, 'email' => 'cashier@hospital.local', 'successful' => false,
                'ip_address' => '203.0.113.77', 'user_agent' => self::MARK.' browser',
            ]);
            $this->backdate($row, now()->subMinutes(10 - $i * 2));
        }
        app(SecurityAlertService::class)->checkFailedLogin('cashier@hospital.local', '203.0.113.77');
    }
}

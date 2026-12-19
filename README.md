# Hospital Management System (HMS)

Complete hospital management system built with Laravel 12, Blade, Tailwind CSS, Alpine.js, Spatie Laravel Permission, DomPDF, Laravel Excel and Chart.js. All 8 phases are complete: foundation, patients/OPD, IPD/emergency/nursing, pharmacy/lab/radiology/OT, billing/accounts/HR/inventory, ambulance/insurance/patient portal/notifications, reports/analytics/security/backups, and final polish with deploy readiness.

## Stack

- **Backend:** Laravel 12 (PHP 8.4), MySQL 8 / MariaDB (SQLite for local tests)
- **Frontend:** Blade + Tailwind CSS + Alpine.js, Chart.js (bundled locally via Vite — no runtime CDNs)
- **Auth:** Laravel Breeze (public registration closed — accounts are created by the admin)
- **Roles & Permissions:** Spatie Laravel Permission — 21 hospital roles, backend-enforced
- **Design:** Design C "White Premium Navy" across the whole software, dark mode support
- **Localization defaults:** PKR, Asia/Karachi, DD-MM-YYYY, English (configurable in Settings)

## Modules

| Phase | Modules |
|---|---|
| 1 | Foundation: home page, login, dashboard, settings/branding, departments, users, roles & permissions, audit logs, login history |
| 2 | Patients (MR numbers, documents, printable card), doctors (schedules, leave, attendance), appointments (DB-safe double-booking prevention, calendar), OPD (tokens, queue, consultation, prescriptions, billing) |
| 3 | IPD admissions (bed board, transfers, discharge), wards & beds, emergency triage (incl. Unknown registration), nursing (vitals + chart, MAR, handovers) |
| 4 | Pharmacy (FEFO dispensing, expired batches blocked, allergy alerts), laboratory (verified-only results), radiology (private images, verified-only reports), operation theatre (no double-booking, pre-op checklist) |
| 5 | Billing & accounts (invoices, discount approval, baqaya/ledger, daily closing), HR & payroll (commission on collected amounts only), inventory (purchase orders, GRN receiving) |
| 6 | Ambulance (fleet, dispatch, trip lifecycle, charges to bill), insurance (companies, policies, claims on finalized invoices), patient portal (MR + phone OTP login, own-record only), notification center (honest sent/queued/failed log, reminders) |
| 7 | Reports & analytics (Excel/PDF/print exports), security hardening (password policy, failed-login alerts, session controls), scheduled backups with admin restore |
| 8 | Final polish: full link sweep, mobile fixes, performance indexes, deploy pack + checklist |

## Roles (21)

Super Admin, Hospital Administrator, Medical Director, Doctor, Consultant, Nurse, Receptionist, Patient, Pharmacist, Laboratory Technician, Pathologist, Radiologist, Radiology Technician, Accountant, Cashier, HR Manager, Inventory Manager, Ward Manager, Operation Theatre Manager, Ambulance Staff, Security Staff.

Permissions are enforced on routes/controllers (Spatie middleware + policies), never by hiding buttons alone. Doctors see only their own patients; the patient portal is a separate OTP session that can only ever open the logged-in patient's own records.

## Local Setup (Laragon / XAMPP)

```bash
git clone https://github.com/code-with-ilyas/Hospital.git
cd Hospital
composer install
cp .env.example .env
```

Set your database in `.env` (MySQL via Laragon/XAMPP), then set the Super Admin:

```env
SUPER_ADMIN_NAME="Super Admin"
SUPER_ADMIN_EMAIL=superadmin@hospital.local
SUPER_ADMIN_PASSWORD=your-strong-password
SEED_DEMO_USERS=true   # local only — creates one demo user per role + demo doctors
```

```bash
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

Open the site (Laragon: `http://hospital.test`) and sign in with the Super Admin email/password from `.env`.

Notes:

- Uploaded images (branding, profile photos) are served from `public/uploads` — **no `storage:link` is needed**. If you have older images in storage, run `php artisan images:migrate-to-public` once.
- Demo users (local only, `SEED_DEMO_USERS=true`): one account per role, e.g. `doctor@hospital.local` / `password`. **Never enable demo users in production** — the seeder also refuses to run in the production environment.
- Production seeding (`php artisan migrate --seed` with `SEED_DEMO_USERS=false`) creates only roles/permissions, settings, departments and the Super Admin from `.env`.

### Professional demo data (A-to-Z)

With `SEED_DEMO_USERS=true`, seeding also loads a full professional demo dataset (`ProfessionalDemoSeeder`): 15 doctors, ~60 patients, 30 days of appointments/OPD journeys, IPD admissions with nursing care, emergency queue, pharmacy stock + dispensing (including an allergy-override example), lab and radiology in every workflow state, OT surgeries, reconciled billing with baqaya aging, HR/payroll, inventory, ambulance trips, insurance claims, patient-portal data, notifications and login history. Every screen looks like a running hospital.

```bash
# Existing local database (adds demo data; safe to re-run — it never duplicates):
php artisan db:seed

# Clean demo database from scratch (WARNING: migrate:fresh deletes ALL local data):
php artisan migrate:fresh --seed
```

Demo logins (password `password` for all): `doctor@hospital.local`, `receptionist@hospital.local`, `nurse@hospital.local`, `pharmacist@hospital.local`, `laboratory-technician@hospital.local`, `pathologist@hospital.local`, `radiologist@hospital.local`, `cashier@hospital.local`, `accountant@hospital.local`, `hr-manager@hospital.local`, `ward-manager@hospital.local`, `operation-theatre-manager@hospital.local`, `ambulance-staff@hospital.local`, `hospital-administrator@hospital.local`.

Patient Portal demo: MR number `MR-000001`, phone `0301-2345678` — request the OTP, then read the code from **Notification Center** (visible in local/testing only). A second demo patient (`MR-000002`) shows an unverified report as "Not Yet Visible".

To remove demo data: set `SEED_DEMO_USERS=false` and run `php artisan migrate:fresh --seed` (production seed = only the Super Admin).

## Server Setup (summary)

The deploy zip (`Hospital-Deploy-19Dec.zip`, delivered separately) already contains `vendor/` and built frontend assets, so the server does not need Composer or Node.

1. Server: PHP 8.4 (extensions: mbstring, xml, curl, zip, gd, intl, pdo_mysql, bcmath, fileinfo), MySQL 8 or MariaDB.
2. Upload and extract the zip into the domain folder; point the document root at `public/` if your panel allows it.
3. Copy `.env.example` to `.env` and set the keys below.
4. Run `php artisan key:generate` and `php artisan migrate --seed`.
5. Make `storage/`, `bootstrap/cache/` and `public/uploads/` writable.
6. Add the scheduler cron (below), log in as Super Admin, and change the password immediately.

Full step-by-step: `Hospital-Deploy-Checklist-19Dec.md` (delivered with the deploy zip).

## Environment Keys

| Key | Purpose |
|---|---|
| `APP_NAME`, `APP_ENV` (`production` live), `APP_KEY` (via `key:generate`), `APP_DEBUG` (`false` live), `APP_URL` | Application basics |
| `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database |
| `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` | First admin account (seeded idempotently; change the password after first login) |
| `SEED_DEMO_USERS` | `false` in production; `true` only for local demo data |
| `MAIL_*` | Optional — email notifications (default `log` driver is safe) |
| `QUEUE_CONNECTION` | `sync` works out of the box; `database` + a queue worker is optional |

## Scheduler & Queue

Add one cron entry (cPanel/DirectAdmin → Cron Jobs):

```cron
* * * * * php /path/to/hospital/artisan schedule:run
```

The scheduler sends appointment/bill-due reminders daily and creates a hospital backup daily at 02:00 (retention: 7 backups, restorable from Admin → Backups).

Queue: the default `sync` connection needs no worker. For busier hospitals, set `QUEUE_CONNECTION=database` and run `php artisan queue:work` under a supervisor/cron.

## Security Notes

- Login is rate-limited; successful and failed logins are recorded in `login_histories`, with alerts on repeated failures.
- Sensitive actions are written to `audit_logs`.
- Medical documents and radiology images are stored privately and streamed only to permitted users — never via public URLs.
- Money is handled in integer paisa server-side; invoice totals are never trusted from the browser.

## Tests

```bash
php artisan test
```

The suite covers every phase, including a Phase 8 link sweep (every page loads for Super Admin and key roles), a full patient → appointment → OPD → invoice → payment smoke flow, and MySQL identifier-length guards. Note: tests run on SQLite; always confirm on your Laragon/MySQL machine before going live.

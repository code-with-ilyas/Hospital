# Hospital Management System (HMS)

Enterprise Hospital Management System built with Laravel 12, Blade, Tailwind CSS, Alpine.js, Spatie Laravel Permission, DomPDF, Laravel Excel and Chart.js.

## Stack

- **Backend:** Laravel 12 (PHP 8.4), MySQL (SQLite for local tests)
- **Frontend:** Blade + Tailwind CSS + Alpine.js, Chart.js (bundled locally via Vite — no runtime CDNs)
- **Auth:** Laravel Breeze (public registration closed — accounts are created by the admin)
- **Roles & Permissions:** Spatie Laravel Permission — 19 hospital roles, backend-enforced
- **Design:** Medical Blue `#2563EB`, Medical Teal `#0D9488`, soft gray background, dark mode support
- **Localization defaults:** PKR, Asia/Karachi, DD-MM-YYYY, English (configurable in Settings)

## Phases

| Phase | Scope | Status |
|---|---|---|
| 1 | Foundation, auth, roles/permissions, home page, login, dashboard, settings | ✅ This PR |
| 2 | Patients, doctors, departments, appointments, OPD | Planned |
| 3 | IPD, admissions, wards & beds, nursing, emergency | Planned |
| 4 | Pharmacy, laboratory, radiology, operation theatre | Planned |
| 5 | Billing, accounts, HR, payroll, inventory, procurement | Planned |
| 6 | Ambulance, insurance, patient portal, notifications | Planned |
| 7 | Reports, analytics, PDF/Excel, audit & security hardening | Planned |
| 8 | Testing, optimization, final polish | Planned |

## Local Setup (Laragon)

```bash
git clone https://github.com/code-with-ilyas/Hospital.git
cd Hospital
composer install
cp .env.example .env
```

Set your database in `.env` (MySQL via Laragon), then set the Super Admin:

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
php artisan storage:link
```

Open the site (Laragon: `http://hospital.test`) and sign in with the Super Admin email/password from `.env`.

Demo users (local only, `SEED_DEMO_USERS=true`): one account per role, e.g. `doctor@hospital.local` / `password`. **Never enable demo users in production.**

## Security Notes

- Permissions are enforced on routes/controllers (Spatie middleware + Form Request authorization), never by hiding buttons alone.
- Login is rate-limited; successful and failed logins are recorded in `login_histories`.
- Sensitive actions are written to `audit_logs`.
- Medical documents (later phases) are stored privately — never via public URLs.

## Tests

```bash
php artisan test
```

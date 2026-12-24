# Baidyanath Payroll

Payroll and HR app for Baidyanath, Jhansi. It covers employees, attendance, leave, salary master, salary processing with PF / ESIC / TDS, payslips and reports.

Built with **Laravel 8**, **MySQL / MariaDB** and the **Vuexy** admin theme.

---

## Features

| Area | What it does |
|---|---|
| **Dashboard** | Salary trend, salary status, department cost and attendance charts. Lists for loss of pay, recent increments, leave waiting for approval and who is on leave today. |
| **Employees** | Master sheet with basic, personal (father's name, DOB, Aadhaar, address), status, PF / ESIC / tax and bank details. Each status has its own date: probation end, notice, separation. Probation ends → the employee becomes **Active** by itself the next day. Email and Aadhaar are unique. Login for an employee is created from the ⋮ menu. |
| **Organization** | Departments and designations, with quick-add from the employee form. |
| **Salary Master** | Salary history per employee: gross, basic, DA, other, optional heads (HRA etc.), loan / other expense, PF rule (₹15,000 or ₹25,000 wage ceiling), ESIC and TDS flags. |
| **Attendance** | Day-wise monthly sheet, and **Quick Attendance** where totals (present / leave / absent) are entered and turned into day-wise entries. Attendance starts from the joining date. |
| **Leave** | Leave types (CL, EL, ML, Comp Off…), apply / approve, extra leave per employee, EL carry forward. |
| **Holidays** | Holiday calendar and weekly offs. |
| **Salary Register** | Generate, recalculate, edit (arrears / incentive / other deduction) and transfer salaries. Payslip PDF after transfer. |
| **Salary corrections** | A transferred salary never changes. If attendance or salary is corrected later, **Correct** shows paid vs. correct salary and the difference is paid extra (Arrears) or recovered (Recovery) in a later month, with the reason on the payslip. |
| **Reports** | Report builder: salary register, PF / ESIC statements, employee master, attendance, leave and more. Multi-select filters, grouping, conditions, saved reports, CSV / Excel / PDF export. |
| **Payroll setup** | Formula components and statutory rules (PF, ESIC, professional tax, income tax). |
| **Users & roles** | Role-based permissions (RBAC). Every page and action checks its permission. |
| **Activity Log** | Who changed what and when, with before / after values, by module. |

---

## Requirements

- PHP **7.4 or newer** (8.x works). Extensions: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`.
- Composer
- MySQL 5.7+ / MariaDB 10.3+ (XAMPP is fine)

---

## Setup

```bash
git clone https://github.com/Sanjeev-sbab/payroll.git
cd payroll_mgmt
composer install
cp .env.example .env
php artisan key:generate
```

Create two databases, `payroll_system` (app) and `payroll_system_test` (tests), then set them in `.env`:

```env
APP_NAME="Baidyanath Payroll"
DB_DATABASE=payroll_system
DB_USERNAME=root
DB_PASSWORD=

# Password of the first admin (used only when the admin is created)
ADMIN_PASSWORD=choose-a-strong-password
```

Create the tables, the first admin, roles, the company, leave types (EL, CL, ML, Comp Off) and the weekly off (Every Sunday):

```bash
php artisan migrate --seed
```

Demo employees only if wanted: `php artisan db:seed --class=DemoDataSeeder`.

### Start again with the old system's data

1. Back up: `C:
mpp\mysql\bin\mysqldump.exe -u root payroll_system > backup.sql`
2. Empty and rebuild: `php artisan migrate:fresh --seed` (deletes **all** data; admin password goes back to `ADMIN_PASSWORD`)
3. Trial import: `php artisan payroll:import-legacy "C:/path/to/csv-folder"`
4. Real import: `php artisan payroll:import-legacy "C:/path/to/csv-folder" --commit`

Run the app:

```bash
php artisan serve
```

Open http://127.0.0.1:8000 and log in as `admin@payroll.local` with the `ADMIN_PASSWORD` you set. **Change this password after the first login.**

---

## Settings worth knowing

| Where | Setting | Meaning |
|---|---|---|
| `config/payroll.php` → `payroll_rules.lock_attendance_after_transfer` | `false` (default) | `true` = attendance of a month whose salary is transferred cannot be changed. `false` = it can be changed, and the difference is settled with **Correct** in the Salary Register. |
| `config/payroll.php` → `probation_months` | `6` | Usual probation length. |
| `.env` → `TRUSTED_PROXIES` | empty / `*` | Set `*` when the app runs behind a tunnel or reverse proxy (Cloudflare Tunnel, Nginx), so links and CSS use `https`. |
| `.env` → `ADMIN_PASSWORD` | — | Password of the first admin user. |

Daily job: `php artisan employees:confirm-probation` makes employees Active when their probation has ended. It also runs by itself once a day on the first request, so cron is optional. With cron, add Laravel's scheduler:

```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

---

## Tests

Tests run on `payroll_system_test` (set in `phpunit.xml`). After new migrations, migrate that database too:

```bash
DB_DATABASE=payroll_system_test php artisan migrate --seed --force
DB_DATABASE=payroll_system_test php artisan db:seed --class=DemoDataSeeder --force
```

The tests use the demo employees, so the demo data is needed on the test database.

On Windows PowerShell:

```powershell
$env:DB_DATABASE='payroll_system_test'; php artisan migrate --seed --force; $env:DB_DATABASE=$null
```

```bash
php artisan test
```

---

## Sharing a demo (Cloudflare Tunnel)

To show the app to someone outside your network without hosting it:

1. Install once (Windows): `winget install --id Cloudflare.cloudflared`
2. Set `TRUSTED_PROXIES=*`, `APP_ENV=production` and `APP_DEBUG=false` in `.env`.
3. Run `php artisan serve`, then in another terminal:
   ```bash
   cloudflared tunnel --url http://127.0.0.1:8000
   ```
4. Share the `https://….trycloudflare.com` link it prints.
5. Press **Ctrl + C** in the tunnel terminal to stop sharing. The link stops working at once.

A quick tunnel is free with no fixed time limit, but the link changes every time and there is no uptime guarantee. Use it for demos only, not for daily work.

---

## Going live — checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] Strong password for the admin user. Use a demo user (not admin) for demos.
- [ ] Database user with a password (not `root` with an empty password)
- [ ] HTTPS, plus `SESSION_SECURE_COOKIE=true` in `.env`
- [ ] Daily database backup
- [ ] `php artisan optimize` and `php artisan view:cache` after each deploy (`php artisan optimize:clear` before changing config)

Built-in protections:
- Permission check on every route.
- CSRF tokens on forms.
- Login locked for 1 minute after 5 wrong passwords.
- Image-only profile uploads saved with a safe extension.
- CSV exports protected against Excel formula injection.
- Activity log of all changes.

---

## Project layout

```
app/Http/Controllers   Pages and actions
app/Repositories       Database work (payroll calculation: PayrollRunRepository)
app/Reports            Report builder datasets and engine
app/Tables             Server-side lists (search, multi-select filters, paging, CSV)
app/Support            Activity logger, attendance lock, constants, helpers
config/payroll.php     Forms, tables, payroll rules
config/field_rules.php Shared field validation rules (front end + back end)
public/js              Page scripts (ES6), AJAX shell, live form validation
public/css/payroll.css App styles (on top of Vuexy)
resources/views        Blade views
```

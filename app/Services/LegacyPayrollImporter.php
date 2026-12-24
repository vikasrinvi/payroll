<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\EmployeeSalaryRate;
use App\Models\Grade;
use App\Models\SalaryHead;
use App\Repositories\SalaryMasterRepository;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Brings in the old payroll system's export (used by `php artisan payroll:import-legacy`
 * and by Admin → Import Old Data):
 *   DESIGNATION.csv   -> designations
 *   DEPARTMENT.csv    -> departments (optional; without it departments are created from the codes)
 *   EMP_MAST.csv      -> employees (+ grades, employee categories)
 *   EMPRATE_MAST.csv  -> salary master (basic, DA, special allowance, colony deduction, fixed TDS)
 *
 * Any of the files may be left out: only those steps run (e.g. EMPRATE_MAST.csv alone brings in the
 * salaries of employees already in the app). At least one of FILES is needed.
 * Safe to run again: everything is matched by its code and updated.
 * A trial run ($commit = false) does everything and then rolls it back.
 */
class LegacyPayrollImporter
{
    private const BANKS = ['HDFC' => 'HDFC Bank', 'AXIS' => 'Axis Bank', 'SBI' => 'State Bank of India', 'PNB' => 'Punjab National Bank', 'ICICI' => 'ICICI Bank'];

    /** [employee code, field, value in file, what was done] */
    private array $issues = [];
    private array $counts = [];

    public const FILES = ['EMP_MAST.csv', 'DESIGNATION.csv', 'EMPRATE_MAST.csv'];

    private SalaryMasterRepository $salaries;

    public function __construct(SalaryMasterRepository $salaries)
    {
        $this->salaries = $salaries;
    }

    /**
     * @return array ok, error, commit, counts [what => [added, updated]], issues [[code, column, value, note]], report_file
     */
    public function run(string $folder, bool $commit): array
    {
        $this->issues = [];
        $this->counts = [];
        $this->employeeRows = [];
        $folder = rtrim($folder, '/\\');
        if (! collect(self::FILES)->contains(function ($file) use ($folder) {
            return $this->has($folder, $file);
        })) {
            return ['ok' => false, 'error' => 'No file to import: add ' . implode(', ', self::FILES), 'commit' => $commit, 'counts' => [], 'issues' => [], 'report_file' => null];
        }

        // Setting up from the old system is not a correction: no automatic arrears / recovery.
        return app(\App\Support\PayrollSync::class)->paused(function () use ($folder, $commit) {
            return $this->runSteps($folder, $commit);
        });
    }

    private function runSteps(string $folder, bool $commit): array
    {
        DB::beginTransaction();
        try {
            // Without DESIGNATION.csv the employees get the titles already in the app.
            $designations = $this->has($folder, 'DESIGNATION.csv')
                ? $this->importDesignations($this->readCsv($folder, 'DESIGNATION.csv'))
                : Designation::whereNotNull('code')->pluck('title', 'code')->all();
            $employeesCsv = $this->has($folder, 'EMP_MAST.csv') ? $this->readCsv($folder, 'EMP_MAST.csv') : [];
            $departments = $this->importDepartments($folder, $employeesCsv);
            $employees = [];
            if ($employeesCsv) {
                $grades = $this->importLookup(Grade::class, $employeesCsv, 'GRADE_CODE');
                $categories = $this->importLookup(EmployeeCategory::class, $employeesCsv, 'EMP_CATG');
                $employees = $this->importEmployees($employeesCsv, $designations, $departments, $grades, $categories);
            }
            // Without EMP_MAST.csv the salaries go to the employees already in the app (by EMP_CODE).
            if ($this->has($folder, 'EMPRATE_MAST.csv')) {
                $this->importSalaries($this->readCsv($folder, 'EMPRATE_MAST.csv'), $employees, $this->salaries);
            }

            $commit ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            return ['ok' => false, 'error' => 'Import stopped, nothing was saved: ' . $e->getMessage(), 'commit' => $commit, 'counts' => [], 'issues' => [], 'report_file' => null];
        }

        return ['ok' => true, 'error' => null, 'commit' => $commit, 'counts' => $this->counts, 'issues' => $this->issues, 'report_file' => $this->writeReport($commit)];
    }

    // ------------------------------------------------------------------ steps

    private function importDesignations(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $code = trim($row['DESIG_CODE'] ?? '');
            if ($code === '') {
                continue;
            }
            $title = $this->clean($row['DESIG_NAME'] ?? '') ?: $code;
            $designation = Designation::updateOrCreate(['code' => $code], [
                'company_id' => $this->companyId(),
                'title' => $title,
                'status' => PayrollConstants::STATUS_ACTIVE,
            ]);
            $this->count('designations', $designation->wasRecentlyCreated);
            $map[$code] = $designation->title;
        }

        return $map;
    }

    /** DEPARTMENT.csv when present (first column = code, second = name); else one department per code used. */
    private function importDepartments(string $folder, array $employees): array
    {
        $names = [];
        if (is_file($folder . DIRECTORY_SEPARATOR . 'DEPARTMENT.csv')) {
            foreach ($this->readCsv($folder, 'DEPARTMENT.csv') as $row) {
                $values = array_values($row);
                if (trim($values[0] ?? '') !== '') {
                    $names[trim($values[0])] = $this->clean($values[1] ?? '') ?: trim($values[0]);
                }
            }
        }
        foreach ($employees as $row) {
            $code = trim($row['DEPT_CODE'] ?? '');
            if ($code !== '' && ! isset($names[$code])) {
                $names[$code] = null; // name not known yet: keep the existing one or use the code
            }
        }

        $map = [];
        foreach ($names as $code => $name) {
            $department = Department::firstOrNew(['code' => $code]);
            $department->fill([
                'company_id' => $department->company_id ?: $this->companyId(),
                'name' => $name ?: ($department->name ?: $code),
                'status' => $department->status ?: PayrollConstants::STATUS_ACTIVE,
            ])->save();
            $this->count('departments', $department->wasRecentlyCreated);
            $map[$code] = $department->id;
        }

        return $map;
    }

    /** Grade / category masters: one row per code (name = code until renamed in the app). */
    private function importLookup(string $model, array $employees, string $column): array
    {
        $map = [];
        foreach (array_unique(array_filter(array_map('trim', array_column($employees, $column)))) as $code) {
            $row = $model::firstOrCreate(['code' => $code], ['name' => $code, 'status' => PayrollConstants::STATUS_ACTIVE]);
            $this->count($column === 'GRADE_CODE' ? 'grades' : 'categories', $row->wasRecentlyCreated);
            $map[$code] = $row->id;
        }

        return $map;
    }

    /** @return array employee code => Employee */
    private function importEmployees(array $rows, array $designations, array $departments, array $grades, array $categories): array
    {
        $saved = [];
        $taken = ['email' => [], 'pf_member_id' => [], 'pan_number' => [], 'esic_ip_number' => []];

        foreach ($rows as $row) {
            $code = trim($row['EMP_CODE']);
            $joining = $this->date($row['JOIN_DATE']);
            if ($code === '' || ! $joining) {
                $this->issue($code, 'JOIN_DATE', $row['JOIN_DATE'] ?? '', 'Skipped: no employee code or joining date');
                continue;
            }

            $existing = Employee::where('employee_code', $code)->first();
            $data = [
                'company_id' => $this->companyId(),
                'employee_code' => $code,
                'name' => $this->name($row['EMP_NAME']),
                'father_name' => $this->name($row['FATHER_NAME']) ?: null,
                'joining_date' => $joining,
                'date_of_birth' => $this->birthDate($code, $row['BIRTH_DATE']),
                'gender' => ['M' => PayrollConstants::GENDER_MALE, 'F' => PayrollConstants::GENDER_FEMALE][strtoupper(trim($row['SEX']))] ?? null,
                'department_id' => $departments[trim($row['DEPT_CODE'])] ?? null,
                'designation' => $designations[trim($row['DESIG_CODE'])] ?? (trim($row['DESIG_CODE']) ?: null),
                'grade_id' => $grades[trim($row['GRADE_CODE'])] ?? null,
                'employee_category_id' => $categories[trim($row['EMP_CATG'])] ?? null,
                'is_dealer_employee' => trim($row['DEALER_EMP_FLAG']) === '1',
                'payment_mode' => ['B' => PayrollConstants::PAYMENT_BANK, 'C' => PayrollConstants::PAYMENT_CASH][strtoupper(trim($row['PAYMENT_MODE']))] ?? null,
                'bank_name' => $this->bankName($row['BANK_CODE']),
                'bank_account_number' => $this->match($code, 'BANK_ACCOUNT', $row['BANK_ACCOUNT'], '/^[0-9]{6,18}$/', '[\s\-]'),
                'mobile' => $this->mobile($code, $row['MOBILE']),
                // PF type: keep the one already chosen, else the current default (e.g. up to 25,000); N = no PF.
                'pf_rule_id' => $this->flag($row['PF_FLAG']) ? (optional($existing)->pf_rule_id ?: optional(\App\Models\StatutoryPayrollRule::defaultPfRule())->id) : null,
                'esic_applicable' => $this->flag($row['ESIC_FLAG']),
                'weekly_off_day' => $this->weeklyOff($code, $row['OFF_DAY'] ?? ''),
            ];

            // Identifiers as in the file (odd formats are listed to check); one already used by another employee stays blank.
            $email = trim((string) $row['EMAIL']);
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->issue($code, 'EMAIL', $email, 'Kept as in the file: not a valid email, please check');
            }
            $data['email'] = $this->unique($code, 'email', 'EMAIL', $email !== '' ? (filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : $email) : null, $row['EMAIL'], $existing, $taken);
            $pf = $this->match($code, 'EPFNO', $row['EPFNO'], '/^[A-Z0-9]*[0-9]{4}$/', '[\s\/\-]', true);
            if ($pf !== null && strlen($pf) <= 5) {
                $this->issue($code, 'EPFNO', $row['EPFNO'], 'Kept as in the file: too short for a PF member ID, please check');
            }
            $data['pf_member_id'] = $this->unique($code, 'pf_member_id', 'EPFNO', $pf, $row['EPFNO'], $existing, $taken);
            $data['pan_number'] = $this->unique($code, 'pan_number', 'PANNO', $this->match($code, 'PANNO', $row['PANNO'], '/^[A-Z]{5}[0-9]{4}[A-Z]$/', '\s', true), $row['PANNO'], $existing, $taken);
            $data['esic_ip_number'] = $this->unique($code, 'esic_ip_number', 'ESICNO', $this->match($code, 'ESICNO', $row['ESICNO'], '/^[0-9]{10}$/', '[\s\-]'), $row['ESICNO'], $existing, $taken);

            // Address parts; "same as present" when both addresses are given and equal.
            $present = $this->addressParts($code, $row, '', 'present');
            $permanent = $this->addressParts($code, $row, 'P', 'permanent');
            $data += $present + $permanent;
            $data['permanent_same_as_present'] = array_filter($present) && array_values($present) === array_values($permanent);

            $data += $this->status($code, $row, $joining);

            $employee = $existing ?: new Employee();
            $employee->fill($data)->save();
            $this->count('employees', ! $existing);
            $saved[$code] = $employee;
        }

        // Second pass: reporting manager by employee code.
        foreach ($rows as $row) {
            $code = trim($row['EMP_CODE']);
            $manager = trim($row['REPORTING_TO']);
            if (! isset($saved[$code]) || $manager === '') {
                continue;
            }
            $managerId = optional($saved[$manager] ?? Employee::where('employee_code', $manager)->first())->id;
            if ($managerId && $managerId !== $saved[$code]->id) {
                $saved[$code]->update(['reporting_to_id' => $managerId]);
            } else {
                $this->issue($code, 'REPORTING_TO', $manager, 'Left blank: no employee with this code');
            }
        }

        return $saved;
    }

    private function importSalaries(array $rows, array $employees, SalaryMasterRepository $salaries): void
    {
        $heads = SalaryHead::pluck('id', 'code');
        $withSalary = [];
        // Oldest first per employee: each row changes the heads from its date, as entered by hand.
        usort($rows, function ($a, $b) {
            return [trim($a['EMP_CODE']), $this->date($a['FROM_DATE'])] <=> [trim($b['EMP_CODE']), $this->date($b['FROM_DATE'])];
        });

        foreach ($rows as $row) {
            $code = trim($row['EMP_CODE']);
            $employee = $employees[$code] ?? Employee::where('employee_code', $code)->first();
            $from = $this->date($row['FROM_DATE']);
            if (! $employee || ! $from) {
                $this->issue($code, 'EMPRATE', $row['FROM_DATE'], 'Salary skipped: employee or FROM_DATE missing');
                continue;
            }
            $withSalary[$code] = true;

            $basic = $this->money($row['BASIC_RATE']);
            $da = $this->money($row['DA_RATE']);
            $hra = $this->money($row['HRA_RATE']);
            $specialAmount = $this->money($row['SPL_ALLOW_RATE']);
            $other = $this->money($row['CONVEYANCE_RATE']) + $this->money($row['ATTD_RATE']) + $this->money($row['WASHING_RATE']) + $this->money($row['VEHICLE_RATE']);
            $tds = $this->money($row['ITAX_RATE']);
            if ($basic >= 100000) {
                $this->issue($code, 'BASIC_RATE', $row['BASIC_RATE'], 'Imported as monthly - looks like a yearly amount, please check');
            }
            // Deductions the app has no head for yet (all 0 in the current export).
            foreach (['ELECTRIC_RATE', 'LIC_RATE', 'TDS_RATE', 'PLIC_RATE', 'CANTEEN_RATE', 'PTAX_RATE'] as $unused) {
                if ($this->money($row[$unused] ?? 0) > 0) {
                    $this->issue($code, $unused, $row[$unused], 'Not imported: no matching salary head yet');
                }
            }

            // Every head of the row (0 = not used from this date).
            $amounts = [
                SalaryHead::BASIC => $basic, SalaryHead::DA => $da, SalaryHead::OTHER => $other, SalaryHead::FIXED_TDS => $tds,
                'special_allowance' => $specialAmount, 'hra' => $hra, 'colony' => $this->money($row['COLONY_RATE']),
            ];
            $rates = [];
            foreach ($amounts as $head => $amount) {
                if (isset($heads[$head])) {
                    $rates[$heads[$head]] = ['value' => $amount, 'type' => 'amount'];
                }
            }

            $same = EmployeeSalaryRate::where('employee_id', $employee->id)->whereDate('effective_from', $from)->exists();
            $salaries->saveSalary($employee->id, $from, $rates, $tds > 0);
            // A salary that ended (TO_DATE): its running heads stop that day.
            if ($to = $this->date($row['TO_DATE'])) {
                EmployeeSalaryRate::where('employee_id', $employee->id)->whereNull('effective_to')
                    ->whereDate('effective_from', '<=', $to)->get()->each->update(['effective_to' => $to]);
            }
            $this->count('salaries', ! $same);
        }

        foreach ($employees as $code => $employee) {
            if (! isset($withSalary[$code])) {
                $this->issue($code, 'EMPRATE', '', 'No salary in EMPRATE_MAST: enter it in Salary Master');
            }
        }
    }

    // ------------------------------------------------------------------ field helpers

    private array $employeeRows = [];

    private function employeeRow(string $code): array
    {
        return $this->employeeRows[$code] ?? [];
    }

    private function has(string $folder, string $file): bool
    {
        return is_file($folder . DIRECTORY_SEPARATOR . $file);
    }

    private function readCsv(string $folder, string $file): array
    {
        $handle = fopen($folder . DIRECTORY_SEPARATOR . $file, 'r');
        $head = fgetcsv($handle);
        $head = array_map(function ($name) {
            return trim(preg_replace('/^\xEF\xBB\xBF/', '', $name), " \"");
        }, $head);
        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if (count($line) === count($head)) {
                $rows[] = array_combine($head, $line);
            }
        }
        fclose($handle);
        if ($file === 'EMP_MAST.csv') {
            foreach ($rows as $row) {
                $this->employeeRows[trim($row['EMP_CODE'])] = $row;
            }
        }

        return $rows;
    }

    private function companyId(): int
    {
        static $id;

        return $id ?: $id = Company::firstOrCreate(['code' => 'DEFAULT'], [
            'name' => 'Baidyanath Payroll', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'status' => PayrollConstants::STATUS_ACTIVE,
        ])->id;
    }

    /**
     * M/D/YYYY (old system) -> Y-m-d.
     *
     * @param  mixed  $value
     */
    private function date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $date = \DateTime::createFromFormat('!n/j/Y', $value) ?: \DateTime::createFromFormat('!Y-m-d', $value);

        return $date ? $date->format('Y-m-d') : null;
    }

    /**
     * @param  mixed  $value
     */
    private function birthDate(string $code, $value): ?string
    {
        $date = $this->date($value);
        if ($date && ($date > now()->subYears(14)->toDateString() || $date < '1940-01-02')) {
            $this->issue($code, 'BIRTH_DATE', $value, 'Kept as in the file: age under 14 or before 1940, please check');
        }

        return $date;
    }

    /** Status from the leaving / confirmation dates. */
    private function status(string $code, array $row, string $joining): array
    {
        $left = $this->date($row['LEFT_DATE']);
        if ($left) {
            return ['status' => PayrollConstants::EMPLOYEE_SEPARATED, 'separation_date' => max($left, $joining)];
        }

        $confirmed = $this->date($row['PERMANENT_DATE']);
        if ($confirmed && ($confirmed < $joining || $confirmed > now()->addYears(2)->toDateString())) {
            $this->issue($code, 'PERMANENT_DATE', $row['PERMANENT_DATE'], 'Kept as in the file: before joining or far in the future, please check');
        }
        $probationEnd = $confirmed ? Carbon::parse($confirmed)->subDay()->toDateString() : null;
        if ($probationEnd && $probationEnd < $joining) {
            $probationEnd = $joining;
        }

        return [
            'status' => $confirmed && $confirmed > now()->toDateString() ? PayrollConstants::EMPLOYEE_PROBATION : PayrollConstants::EMPLOYEE_ACTIVE,
            'probation_end_date' => $probationEnd,
            'separation_date' => null,
        ];
    }

    /**
     * @param  mixed  $value
     */
    private function clean($value): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }

    /**
     * AMRIT PAL SINGH -> Amrit Pal Singh (names only; codes and titles stay as they are).
     *
     * @param  mixed  $value
     */
    private function name($value): string
    {
        $value = $this->clean($value);

        return $value === '' ? '' : ucwords(strtolower($value), " .-'");
    }

    /**
     * @param  mixed  $code
     */
    private function bankName($code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : (self::BANKS[$code] ?? $code);
    }

    /**
     * OFF_DAY (SUN, MON…): the company's weekly off stays empty (= default); another day is stored 0-6.
     *
     * @param  mixed  $value
     */
    private function weeklyOff(string $code, $value): ?int
    {
        $value = strtoupper(trim((string) $value));
        if ($value === '') {
            return null;
        }
        $day = array_search($value, ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'], true);
        if ($day === false) {
            $this->issue($code, 'OFF_DAY', $value, 'Ignored: not a day name; company weekly off used');

            return null;
        }

        return \App\Support\WeeklyOff::defaultDays() === [$day] ? null : $day;
    }

    /**
     * @param  mixed  $value
     */
    private function flag($value): bool
    {
        return strtoupper(trim((string) $value)) === 'Y';
    }

    /**
     * @param  mixed  $value
     */
    private function money($value): float
    {
        return round((float) $value, 2);
    }

    /**
     * @param  mixed  $value
     */
    private function mobile(string $code, $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if ($digits === '') {
            return null;
        }
        $digits = preg_replace('/^(91|0)(?=[6-9][0-9]{9}$)/', '', $digits);
        if (! preg_match('/^[6-9][0-9]{9}$/', $digits)) {
            $this->issue($code, 'MOBILE', $value, 'Left blank: not a 10-digit mobile number');

            return null;
        }

        return $digits;
    }

    /**
     * Value matching the pattern (after removing $strip), else blank and noted.
     *
     * @param  mixed  $value
     */
    private function match(string $code, string $column, $value, string $pattern, string $strip, bool $upper = false): ?string
    {
        $value = preg_replace('/' . $strip . '/', '', trim((string) $value));
        $value = $upper ? strtoupper($value) : $value;
        if ($value === '') {
            return null;
        }
        if (! preg_match($pattern, $value)) {
            $this->issue($code, $column, $value, 'Kept as in the file: not in the usual format, please check');
        }

        return $value;
    }

    /**
     * @param  mixed  $original
     */
    private function unique(string $code, string $field, string $column, ?string $value, $original, ?Employee $existing, array &$taken): ?string
    {
        if ($value === null) {
            return null;
        }
        $usedByOther = isset($taken[$field][$value])
            || Employee::where($field, $value)->when($existing, function ($query) use ($existing) {
                $query->where('id', '!=', $existing->id);
            })->where('employee_code', '!=', $code)->exists();
        if ($usedByOther) {
            $this->issue($code, $column, $value, 'Left blank: the same number is already on another employee (it must be unique)');

            return null;
        }
        $taken[$field][$value] = true;

        return $value;
    }

    /**
     * Address parts for employees.<kind>_line1 … _pincode ($prefix '' = present ADD1…, 'P' = permanent PADD1…).
     * Line 2 joins ADD2 and ADD3; the state is kept as its code (UP, MP…); a wrong PIN is left blank.
     */
    private function addressParts(string $code, array $row, string $prefix, string $kind): array
    {
        $state = strtoupper($this->clean($row[$prefix . 'STATE_CODE'] ?? ''));
        if ($state !== '' && ! isset(PayrollConstants::indianStates()[$state])) {
            $this->issue($code, $prefix . 'STATE_CODE', $state, 'Left blank: unknown state code');
            $state = '';
        }
        $pin = preg_replace('/\s/', '', (string) ($row[$prefix . 'PIN'] ?? ''));
        if ($pin !== '' && ! preg_match('/^[1-9][0-9]{5}$/', $pin)) {
            $this->issue($code, $prefix . 'PIN', $pin, 'Left blank: not a 6-digit PIN code');
            $pin = '';
        }
        $line2 = implode(', ', array_filter([$this->clean($row[$prefix . 'ADD2'] ?? ''), $this->clean($row[$prefix . 'ADD3'] ?? '')]));

        return [
            $kind . '_line1' => mb_substr($this->clean($row[$prefix . 'ADD1'] ?? ''), 0, 150) ?: null,
            $kind . '_line2' => mb_substr($line2, 0, 150) ?: null,
            $kind . '_city' => mb_substr($this->clean($row[$prefix . 'CITY'] ?? ''), 0, 80) ?: null,
            $kind . '_district' => mb_substr($this->clean($row[$prefix . 'DISTRICT'] ?? ''), 0, 80) ?: null,
            $kind . '_state' => $state ?: null,
            $kind . '_pincode' => $pin ?: null,
        ];
    }

    // ------------------------------------------------------------------ report

    private function count(string $what, bool $created): void
    {
        $this->counts[$what][$created ? 'added' : 'updated'] = ($this->counts[$what][$created ? 'added' : 'updated'] ?? 0) + 1;
    }

    /**
     * @param  mixed  $value
     */
    private function issue(string $code, string $column, $value, string $note): void
    {
        $this->issues[] = [$code, $column, (string) $value, $note];
    }

    /** "Column: what happened" => number of employees, most first. */
    public static function summary(array $issues): array
    {
        return collect($issues)->groupBy(function ($issue) {
            return $issue[1] . ': ' . $issue[3];
        })->map->count()->sortDesc()->all();
    }

    /** Row-by-row list of what was left blank / skipped (storage/app/imports). */
    private function writeReport(bool $commit): string
    {
        $dir = storage_path('app/imports');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . 'legacy-import-' . now()->format('Ymd-His') . ($commit ? '' : '-trial') . '.csv';
        $out = fopen($file, 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Employee code', 'Column', 'Value in file', 'What happened']);
        foreach ($this->issues as $issue) {
            fputcsv($out, \App\Support\CsvCell::row($issue));
        }
        fclose($out);

        return $file;
    }
}

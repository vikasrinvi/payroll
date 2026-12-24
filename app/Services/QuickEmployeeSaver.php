<?php

namespace App\Services;

use App\Http\Requests\Employees\StoreEmployeeRequest;
use App\Http\Requests\Employees\UpdateEmployeeRequest;
use App\Models\Employee;
use App\Repositories\EmployeeRepository;
use App\Support\PayrollConstants;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves Quick Employee rows (changed and new employees) in one transaction: each row is checked
 * exactly like the Employee form, and when any row is wrong nothing is saved and those rows are named.
 * Run in the background (App\Jobs\QuickEmployeeSaveJob).
 */
class QuickEmployeeSaver
{
    /**
     * A changed box also has these checked (they depend on it): PF turned Yes needs the UAN / Member ID,
     * ESIC turned Yes needs the IP number.
     */
    private const CHECKED_WITH = [
        'pf_rule_id' => ['uan_number', 'pf_member_id'],
        'esic_applicable' => ['esic_ip_number'],
    ];

    private EmployeeRepository $employees;

    private EmployeeService $employeeService;

    public function __construct(EmployeeRepository $employees, EmployeeService $employeeService)
    {
        $this->employees = $employees;
        $this->employeeService = $employeeService;
    }

    /**
     * @param  array  $rows  employee id or "new-N" => [field => value]
     * @return array [added, changed]
     */
    public function save(array $rows): array
    {
        $existing = Employee::whereIn('id', array_filter(array_keys($rows), 'is_numeric'))->get()->keyBy('id');
        $fields = array_keys(\App\Http\Controllers\QuickEmployeeController::COLUMNS);

        $problems = [];
        $added = 0;
        $changed = 0;
        DB::beginTransaction();
        try {
            $line = 0;
            foreach ($rows as $key => $values) {
                $line++;
                $values = array_intersect_key(is_array($values) ? $values : [], array_flip($fields));
                // Trimmed, and an empty box is null, as the web middleware does for the Employees form.
                $values = array_map(function ($value) {
                    $value = is_string($value) ? trim($value) : $value;

                    return $value === '' ? null : $value;
                }, $values);
                $employee = is_numeric($key) ? $existing->get((int) $key) : null;
                if (is_numeric($key) && ! $employee) {
                    continue;
                }
                if (! $employee && ! array_filter($values, function ($value) { return $value !== null; })) {
                    continue; // an empty new row
                }
                $label = $employee ? $employee->name . ' (' . $employee->employee_code . ')' : __('messages.employee.quick_new_row', ['row' => $line, 'name' => $values['name'] ?? '']);
                $point = DB::transactionLevel();
                DB::beginTransaction();
                try {
                    // Checked and saved one by one inside one transaction, so two rows cannot take the same code.
                    if ($employee) {
                        // Only the boxes that changed are checked: an old value left as it is (e.g. a name
                        // with brackets from the old data) does not stop the save, and stays as it was.
                        $this->employeeService->update($employee, $this->validated(UpdateEmployeeRequest::class, array_merge($employee->formRecord(), $values), $employee, array_keys($values)));
                        $changed++;
                    } else {
                        $this->employeeService->create($this->validated(StoreEmployeeRequest::class, array_merge($this->newRecord(), $values), null));
                        $added++;
                    }
                    DB::commit();
                } catch (ValidationException $exception) {
                    // Only this row goes back; the others are saved, and this one can be fixed and saved again.
                    DB::rollBack($point);
                    $problems[] = $label . ': ' . collect($exception->errors())->flatten()->first();
                }
            }
            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
        if ($problems) {
            throw ValidationException::withMessages(['rows_json' => __('messages.employee.quick_some_refused', ['count' => count($problems), 'saved' => $added + $changed, 'errors' => implode(' ', array_slice($problems, 0, 10))])]);
        }

        return [$added, $changed];
    }

    /**
     * One row through the Employee form's own request: same clean-up, rules and messages.
     * With $changed (fields changed on the sheet), only those (and the fields that depend on them)
     * must pass; another field that fails is left out of the save, so it keeps its old value.
     */
    private function validated(string $requestClass, array $input, ?Employee $employee, ?array $changed = null): array
    {
        $request = $requestClass::create('/employees/quick', $employee ? 'PUT' : 'POST', $input);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $route = new Route($employee ? 'PUT' : 'POST', 'employees/quick', []);
        $route->parameters = $employee ? ['employee' => $employee] : [];
        $request->setRouteResolver(function () use ($route) {
            return $route;
        });
        $request->setUserResolver(function () {
            return auth()->user();
        });
        try {
            $request->validateResolved();
        } catch (ValidationException $exception) {
            if ($changed === null) {
                throw $exception;
            }
            $checked = $changed;
            foreach ($changed as $field) {
                $checked = array_merge($checked, self::CHECKED_WITH[$field] ?? []);
            }
            $validator = $exception->validator;
            $failing = array_keys($validator->errors()->messages());
            $ownErrors = array_filter($failing, function ($key) use ($checked) {
                return in_array(explode('.', $key)[0], $checked, true);
            });
            if ($ownErrors) {
                throw ValidationException::withMessages(array_intersect_key($validator->errors()->messages(), array_flip($ownErrors)));
            }

            // Everything with a rule that passed; the failing old values are not saved again.
            $skip = array_map(function ($key) {
                return explode('.', $key)[0];
            }, $failing);

            return array_diff_key(array_intersect_key($validator->valid(), $validator->getRules()), array_flip($skip));
        }

        return $request->validated();
    }

    /** A new employee as the Employee form starts one: active, company PF type, ESIC / PT / pension on. */
    public function newRecord(): array
    {
        return [
            'employment_status' => 'active',
            'employment_stage' => PayrollConstants::EMPLOYEE_ACTIVE,
            'employee_category_id' => \App\Support\CategoryFilter::defaultKey(),
            'pf_rule_id' => $this->employees->defaultPfRuleId(),
            'esic_applicable' => 1,
            'eps_applicable' => 1,
            'pt_applicable' => 1,
            'is_dealer_employee' => 0,
            'permanent_same_as_present' => 1,
            'payment_mode' => PayrollConstants::PAYMENT_BANK,
        ];
    }

}

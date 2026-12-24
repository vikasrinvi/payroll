<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\PayrollComponent;
use App\Repositories\PayrollComponentRepository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayrollComponentController extends Controller
{
    use RendersAjax;

    private PayrollComponentRepository $components;

    private \App\Services\PayrollFormulaService $payrollFormulaService;
    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(PayrollComponentRepository $components, \App\Services\PayrollFormulaService $payrollFormulaService, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->payrollFormulaService = $payrollFormulaService;
        $this->tableRegistry = $tableRegistry;
        $this->components = $components;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.components', $this->sheetData());
    }

    public function store(Request $request)
    {
        $this->components->create($this->validated($request));

        return $this->saved($request, __('messages.component.saved'));
    }

    public function update(Request $request, PayrollComponent $payrollComponent)
    {
        $this->components->update($payrollComponent, $this->validated($request, $payrollComponent));

        return $this->saved($request, __('messages.component.updated'));
    }

    public function activate(Request $request, PayrollComponent $payrollComponent)
    {
        $this->components->activate($payrollComponent);

        return $this->saved($request, __('messages.component.activated'));
    }

    public function destroy(Request $request, PayrollComponent $payrollComponent)
    {
        $this->components->deactivate($payrollComponent);

        return $this->saved($request, __('messages.component.inactive'));
    }

    private function validated(Request $request, ?PayrollComponent $payrollComponent = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', new \App\Rules\FieldRule('slug_code'), Rule::unique('payroll_components', 'code')->ignore(optional($payrollComponent)->id)],
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'component_type' => ['required', 'in:earning,deduction,contribution,provision'],
            'salary_treatment_id' => ['required_without:pay_treatment', 'nullable', 'integer', 'exists:salary_treatments,id'],
            'pay_treatment' => ['nullable', 'in:earning,employee_deduction,ctc_deduction,company_cost_only'],
            'calculation_type' => ['required', 'in:formula,fixed'],
            'formula' => ['required_if:calculation_type,formula', 'nullable', 'string', 'max:1000'],
            'amount' => ['required_if:calculation_type,fixed', 'nullable', 'numeric', 'min:0'],
            'sequence' => ['required', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['required', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', Rule::exists('employee_categories', 'id')->whereNull('deleted_at')],
        ]);
        $data['categories'] = $this->categoriesFor($data);

        // A formula must work before it is saved (otherwise salary calculation would stop on it).
        if ($data['calculation_type'] === 'formula') {
            $problem = $this->payrollFormulaService->problem($data['formula'] ?? '', $this->variableNames());
            if ($problem !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['formula' => $problem]);
            }
        }

        // Only the old effect code sent (older forms / imports): use its master row.
        if (empty($data['salary_treatment_id']) && ! empty($data['pay_treatment'])) {
            $data['salary_treatment_id'] = $this->components->treatmentIdByCode($data['pay_treatment']);
        }
        unset($data['pay_treatment']); // set from the treatment's effect by the model

        $data['is_active'] = $request->boolean('is_active');
        // Only one of the two is used in the salary: the other is cleared so the rule shows what it does.
        $data['amount'] = $data['calculation_type'] === 'fixed' ? (float) ($data['amount'] ?? 0) : 0;
        if ($data['calculation_type'] === 'fixed') {
            $data['formula'] = null;
        }
        $data['sequence'] = (int) $data['sequence'];

        return $data;
    }

    /** Employee Categories the rule is for: a category user's is always their own. */
    private function categoriesFor(array $data): array
    {
        $limit = \App\Support\CategoryAccess::limit();

        return $limit !== null ? [$limit] : array_values(array_filter((array) ($data['categories'] ?? [])));
    }

    /** Formula Rules page answer after a change (also used by the salary treatment master). */
    public function respond(Request $request, string $message)
    {
        return $this->saved($request, $message);
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('payroll.components', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('payroll-components.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.payroll_components');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'componentsTable' => $this->tableRegistry->render('payroll_components', request()),
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.payroll_component'),
            'availableVariables' => $this->variableNames(),
            'payTreatmentLabels' => config('payroll.pay_treatments'),
            'treatmentsTable' => $this->tableRegistry->render('salary_treatments', request()),
            'salaryTreatmentOptions' => \App\Models\SalaryTreatment::forSelect(),
        ];
    }
    /** Words a formula may use (salary values, attendance, PF / ESIC figures, salary heads). */
    private function variableNames(): array
    {
        return array_merge([
            'gross', 'basic', 'da', 'other', 'loan_amount', 'other_expense',
            'hra', 'allowance', 'fixed_deduction', 'per_day_salary', 'leave_day_basis', 'leave_pay_wage',
            'working_days', 'salary_days', 'days_present', 'unpaid_days', 'paid_leave_days', 'pre_joining_unpaid_days',
            'earned_ratio', 'earned_basic', 'earned_da', 'earned_gross',
            'pf_wage', 'pf_basic_ceiling', 'employee_pf_rate', 'employer_pf_rate', 'employer_pension_rate',
            'employee_pf_amount', 'employer_pf_amount', 'employer_pension_amount',
            'esic_wage', 'esic_gross_ceiling', 'esic_employee_rate', 'esic_employer_rate',
            'employee_esic_amount', 'employer_esic_amount',
            'gratuity_rate',
        ], config('payroll.payroll_rules.bonus.enabled') ? ['bonus_gross_ceiling', 'bonus_wage_ceiling', 'bonus_rate'] : [], [
            'monthly_tax',
        ], $this->components->salaryHeadVariables());
    }

    /** Live help under the formula box: what it means, and its amount on a sample salary. */
    public function preview(Request $request, \App\Services\PayrollFormulaService $formulas)
    {
        $formula = (string) $request->query('formula', '');
        $problem = $formulas->problem($formula, $this->variableNames());
        if ($problem !== null) {
            return response()->json(['ok' => false, 'message' => $problem]);
        }

        $sample = array_fill_keys($this->variableNames(), 0);
        $sample = array_merge($sample, [
            'gross' => 20000, 'basic' => 10000, 'da' => 1000, 'other' => 9000, 'earned_gross' => 20000, 'earned_basic' => 10000, 'earned_da' => 1000,
            'earned_ratio' => 1, 'working_days' => 26, 'salary_days' => 30, 'days_present' => 26, 'per_day_salary' => round(20000 / 30, 2), 'leave_day_basis' => 26, 'leave_pay_wage' => 20000, 'paid_leave_days' => 1,
            'pf_wage' => 11000, 'employee_pf_rate' => 0.12, 'employer_pf_rate' => 0.12, 'employee_pf_amount' => 1320, 'employer_pf_amount' => 1320,
            'esic_wage' => 20000, 'esic_gross_ceiling' => 21000, 'esic_employee_rate' => 0.0075, 'esic_employer_rate' => 0.0325,
            'employee_esic_amount' => 150, 'employer_esic_amount' => 650,
        ]);

        return response()->json([
            'ok' => true,
            'message' => \App\Support\FormulaText::describe($formula) . ' · ' . __('messages.formula.example', [
                'amount' => number_format($formulas->evaluate($formula, $sample), 2),
            ]),
        ]);
    }
}

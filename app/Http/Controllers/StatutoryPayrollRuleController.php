<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\StatutoryPayrollRule;
use App\Repositories\StatutoryPayrollRuleRepository;
use Illuminate\Http\Request;

class StatutoryPayrollRuleController extends Controller
{
    use RendersAjax;

    private StatutoryPayrollRuleRepository $statutoryRules;

    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(StatutoryPayrollRuleRepository $statutoryRules, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->tableRegistry = $tableRegistry;
        $this->statutoryRules = $statutoryRules;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.statutory-rules', $this->sheetData());
    }

    public function store(Request $request)
    {
        $this->statutoryRules->create($this->validated($request));

        return $this->saved($request, __('messages.statutory.saved'));
    }

    public function update(Request $request, StatutoryPayrollRule $statutoryRule)
    {
        $this->statutoryRules->update($statutoryRule, $this->validated($request));

        return $this->saved($request, __('messages.statutory.updated'));
    }

    public function activate(Request $request, StatutoryPayrollRule $statutoryRule)
    {
        $this->statutoryRules->activate($statutoryRule);

        return $this->saved($request, __('messages.statutory.activated'));
    }

    public function destroy(Request $request, StatutoryPayrollRule $statutoryRule)
    {
        $this->statutoryRules->deactivate($statutoryRule);

        return $this->saved($request, __('messages.statutory.inactive'));
    }

    private function validated(Request $request): array
    {
        // "12%" or "0.12": both stored as 0.12.
        foreach (['employee_rate', 'employer_rate', 'pension_rate'] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => \App\Support\Percent::parse($request->input($field))]);
            }
        }

        $data = $request->validate([
            'rule_type' => ['required', \Illuminate\Validation\Rule::in([StatutoryPayrollRule::PF, StatutoryPayrollRule::ESIC])],
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'wage_basis_id' => ['required', 'integer', 'exists:wage_bases,id'],
            'wage_ceiling' => ['nullable', 'numeric', 'min:0'],
            'employee_rate' => ['required', 'numeric', 'min:0', 'max:1'],
            'employer_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'pension_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
        ], [
            'employee_rate.*' => __('messages.rate_format'),
            'employer_rate.*' => __('messages.rate_format'),
            'pension_rate.*' => __('messages.rate_format'),
        ]);
        $data['status'] = (int) $data['status'];

        $data['effective_to'] = ($data['effective_to'] ?? null) ?: null;
        $data['wage_ceiling'] = ($data['wage_ceiling'] ?? null) === null || $data['wage_ceiling'] === '' ? null : (float) $data['wage_ceiling'];
        $data['employee_rate'] = (float) $data['employee_rate'];
        $data['employer_rate'] = (float) ($data['employer_rate'] ?? 0);
        $data['pension_rate'] = (float) ($data['pension_rate'] ?? 0);

        return $data;
    }

    /** Statutory Rules page answer after a change (also used by the wage basis master). */
    public function respond(Request $request, string $message)
    {
        return $this->saved($request, $message);
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('payroll.statutory-rules', $this->sheetData())->render(),
            ]);
        }

        return redirect()->route('payroll-rules.index')->with('status', $message);
    }

    private function sheetData(): array
    {
        $tableConfig = config('payroll.tables.statutory_payroll_rules');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);

        return [
            'rulesTable' => $this->tableRegistry->render('statutory_payroll_rules', request()),
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.statutory_payroll_rule'),
        ] + $this->statutoryRules->pageData();
    }
}

<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Payroll /</span> Formula Rules @include('shared.page-help', ['key' => 'formula_rules'])</h4>
    <p class="text-muted mb-0">Each row is one line of the payslip. Every month the salary is built from these lines, top to bottom.</p>
</div>

<div class="card mb-4" data-formula-preview-url="{{ route('payroll-components.formula-preview') }}">
    <div class="card-body small">
        <div class="fw-semibold mb-2"><i class="ti ti-help-circle me-1"></i>Do I need to change anything here?</div>
        <ul class="mb-3 ps-3">
            <li><strong>Usually no.</strong> Salary amounts come from <em>Salary Master</em>, PF / ESIC choice from <em>Employees</em>, and PF / ESIC rates and limits from <em>Statutory Rules</em>.</li>
            <li>Use this page only to add a line for everyone, e.g. a <em>fixed</em> canteen deduction of ₹200 (choose <em>Fixed Amount</em>), or a <em>%</em> based line such as 10% of Basic (choose <em>Formula</em> and write <code>basic * 10%</code> or <code>basic * 0.10</code>).</li>
            <li><strong>Type</strong>: Earning = paid to the employee · Deduction = cut from salary · Contribution / Provision = company cost (not in the salary). An <em>Inactive</em> line is not used.</li>
        </ul>
        <details>
            <summary class="fw-semibold">Words you can use in a formula</summary>
            <div class="row g-1 mt-2">
                @foreach($availableVariables as $variable)
                    <div class="col-md-4 col-lg-3"><code>{{ $variable }}</code> = {{ \App\Support\FormulaText::words()[$variable] ?? $variable }}</div>
                @endforeach
            </div>
            @php
                // Suggestions for the Formula box (shared/form-modal data-autocomplete="formula").
                $formulaWords = collect($availableVariables)->unique()->map(function ($variable) {
                    return ['word' => $variable, 'text' => \App\Support\FormulaText::words()[$variable] ?? ''];
                })->values()->merge([
                    ['word' => 'min(', 'text' => 'smaller of two values: min(a, b)'],
                    ['word' => 'max(', 'text' => 'bigger of two values: max(a, b)'],
                    ['word' => 'round(', 'text' => 'round to rupees: round(a)'],
                    ['word' => 'iflte(', 'text' => 'if a ≤ b then x else y: iflte(a, b, x, y)'],
                    ['word' => 'ifgte(', 'text' => 'if a ≥ b then x else y'],
                    ['word' => 'iflt(', 'text' => 'if a < b then x else y'],
                    ['word' => 'ifgt(', 'text' => 'if a > b then x else y'],
                    ['word' => 'ifeq(', 'text' => 'if a = b then x else y'],
                ]);
            @endphp
            <script type="application/json" data-formula-words>@json($formulaWords)</script>
            <div class="text-muted mt-2">Helpers: <code>min(a, b)</code> smaller of · <code>max(a, b)</code> bigger of · <code>round(a)</code> · <code>iflte(a, b, x, y)</code> if a ≤ b then x else y (also <code>ifgte</code>, <code>iflt</code>, <code>ifgt</code>, <code>ifeq</code>).</div>
        </details>
    </div>
</div>
@include('shared.server-table', ['table' => $componentsTable])

@php
    $canManage = $can('payroll_components.manage');
    $effects = $treatmentEffects;
@endphp

{{-- Salary treatment master: a name and what it does to the salary. Pick one in each rule above. --}}
<div class="mt-4">
    @include('shared.server-table', ['table' => $treatmentsTable])
</div>

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Add Payroll Rule',
    'storeAction' => route('payroll-components.store'),
    'fields' => $formFields,
    'selectOptions' => ['salary_treatments' => $salaryTreatmentOptions, 'employee_categories' => $employeeCategoryOptions],
])

@if($canManage)
    @include('shared.form-modal', [
        'modalId' => 'salaryTreatmentModal',
        'title' => 'Add Salary Treatment',
        'storeAction' => route('payroll-components.salary-treatments.store'),
        'fields' => config('payroll.forms.salary_treatment'),
        'selectOptions' => ['treatment_effects' => $effects],
    ])
    {{-- "+" next to Salary Treatment in the rule form. --}}
    @include('shared.quick-add-modal', [
        'type' => 'salary_treatment',
        'title' => __('messages.salary_treatment.quick_title'),
        'hint' => __('messages.salary_treatment.quick_hint'),
        'action' => route('payroll-components.salary-treatments.store'),
        'fields' => array_map(function (array $field) use ($effects) {
            return ($field['name'] ?? null) === 'effect' ? $field + ['options' => $effects] : $field;
        }, config('payroll.forms.salary_treatment')),
    ])
@endif

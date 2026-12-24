<div class="mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Employees / <a href="{{ route('salary-master.index') }}" data-ajax-link>Salary Master</a> /</span> {{ $employee->name }}</h4>
        <p class="text-muted mb-0">{{ $employee->employee_code }} · {{ $employee->designation ?: 'No designation' }} · {{ optional($employee->department)->name ?: 'No department' }}. Full salary history: current first, then upcoming, then previous.</p>
    </div>
    <a href="{{ route('salary-master.index') }}" class="btn btn-label-secondary" data-ajax-link><i class="ti ti-arrow-left me-1"></i> Back to Salary Master</a>
</div>

<div class="card" data-ajax-pages>
    <div class="card-body salary-history-panel">
        @include('salary-master.partials.history-tables', [
            'employee' => $employee,
            'heads' => $heads,
            'changes' => $changesPager->items(),
            'changesTotal' => $changesPager->total(),
            'rates' => $ratesPager->items(),
            'ratesTotal' => $ratesPager->total(),
            'changesPager' => $changesPager,
            'ratesPager' => $ratesPager,
        ])
    </div>
</div>

@include('shared.form-modal', [
    'modalId' => 'salaryRateModal',
    'title' => 'Edit Salary Rate',
    'storeAction' => route('salary-master.index'),
    'fields' => config('payroll.forms.salary_rate'),
])

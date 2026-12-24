<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Attendance /</span> Holiday Calendar @include('shared.page-help', ['key' => 'holidays'])</h4>
    <p class="text-muted mb-0">Company holidays and weekly offs. Attendance and salary follow this calendar automatically.</p>
</div>

@include('attendance.partials.weekly-off-card')

@include('shared.server-table', ['table' => $holidaysTable, 'headerButtons' => 'attendance.partials.quick-holiday-button'])

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Add Holiday',
    'storeAction' => route('holidays.store'),
    'fields' => $formFields,
    'selectOptions' => ['employee_categories' => $categoryOptions],
])

@include('attendance.partials.quick-holiday-calendar')

<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Organization /</span> Departments @include('shared.page-help', ['key' => 'departments'])</h4>
    <p class="text-muted mb-0">Manage department masters used across employee and payroll sheets.</p>
</div>

@include('shared.server-table', ['table' => $departmentsTable])

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Add Department',
    'storeAction' => route('departments.store'),
    'fields' => $formFields,
])

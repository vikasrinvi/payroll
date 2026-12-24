<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Organization /</span> Designations @include('shared.page-help', ['key' => 'designations'])</h4>
    <p class="text-muted mb-0">Manage role titles and grade labels for employee setup.</p>
</div>

@include('shared.server-table', ['table' => $designationsTable])

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Add Designation',
    'storeAction' => route('designations.store'),
    'fields' => $formFields,
])

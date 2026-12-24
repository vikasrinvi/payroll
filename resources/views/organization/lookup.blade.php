<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Organization /</span> {{ __('help.' . $helpKey . '.title') }} @include('shared.page-help', ['key' => $helpKey])</h4>
    <p class="text-muted mb-0">{{ __('help.' . $helpKey . '.purpose') }}</p>
</div>

@include('shared.server-table', ['table' => $lookupTable])

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => $tableConfig['add_title'],
    'storeAction' => $storeAction,
    'fields' => $formFields,
])

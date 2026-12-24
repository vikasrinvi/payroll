@php
    // $size: modal-lg, or modal-xl when a field is narrow (col-md-2 / col-md-3, four or more per row),
    // so every value stays readable in its box.
    $narrow = collect($fields)->contains(function ($field) {
        return (bool) preg_match('/\bcol-md-[23]\b/', $field['class'] ?? '');
    });
    $size = $size ?? ($narrow ? 'modal-xl' : 'modal-lg');
    // Which form this is, for the (i) text of each field (resources/lang/en/field_help.php).
    $formKey = $formKey ?? \App\Support\FieldHelp::formKey($fields);
@endphp
<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog {{ $size }} modal-simple modal-dialog-centered">
        <div class="modal-content p-3 p-md-4">
            <div class="modal-body">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                <div class="text-center mb-4">
                    <h3 class="mb-2" data-modal-title>{{ $title }}</h3>
                </div>
                {{-- One (i) for the whole form: what each field is for (resources/lang/en/field_help.php). --}}
                @include('shared.form-info', ['id' => $modalId . 'Info', 'class' => 'mb-3', 'title' => $title . ' – ' . __('field_help.title'), 'items' => collect($fields)->filter(function ($field) {
                    return ! empty($field['name']) && ! in_array($field['type'] ?? 'text', ['heading', 'note', 'hidden'], true);
                })->map(function ($field) use ($formKey) {
                    return [$field['label'] ?? $field['name'], \App\Support\FieldHelp::text($formKey, $field)];
                })->all()])
                <form method="POST" action="{{ $storeAction }}" data-store-action="{{ $storeAction }}" data-ajax-form data-common-modal-form class="row g-3">
                    @csrf
                    <input type="hidden" name="_method" value="POST" data-method-field>
                    @foreach($fields as $field)
                        @php
                            $type = $field['type'] ?? 'text';
                        @endphp
                        @if($type === 'heading')
                            {{-- Section title inside a long form. --}}
                            <div class="col-12 form-section-title">{{ $field['label'] }}</div>
                            @continue
                        @endif
                        @if($type === 'open')
                            {{-- Starts a column holding its own row of fields (e.g. present | permanent address). --}}
                            <div class="{{ $field['class'] ?? 'col-md-6' }}"><div class="row g-3">
                            @continue
                        @endif
                        @if($type === 'close')
                            </div></div>
                            @continue
                        @endif
                        @if($type === 'subheading')
                            <div class="col-12 fw-semibold">{{ $field['label'] }}</div>
                            @continue
                        @endif
                        @if($type === 'note')
                            {{-- Information line filled by the page script. --}}
                            <div class="col-12"><div class="alert alert-info small mb-0" data-form-note="{{ $field['name'] }}">{{ $field['label'] ?? '' }}</div></div>
                            @continue
                        @endif
                        @php
                            $fieldName = $field['name'];
                            $class = $field['class'] ?? 'col-md-6';
                            $value = $field['default'] ?? '';
                            $required = $field['required'] ?? false;
                            $step = $field['step'] ?? '0.01';
                            $min = $field['min'] ?? '0';
                            // show_if => [other field, value]: shown only while that field has that value; required too unless show_if_optional.
                            $showIf = $field['show_if'] ?? null;
                            $showIfOptional = ! empty($field['show_if_optional']);
                        @endphp
                        <div class="{{ $class }}" @if($showIf) data-show-if="{{ $showIf[0] }}" data-show-if-value="{{ $showIf[1] }}" @if($showIfOptional) data-show-if-optional @endif @endif>
                            @if($type === 'checkbox')
                                {{-- Unticked sends 0 (hidden input), ticked sends 1. --}}
                                <input type="hidden" name="{{ $fieldName }}" value="0">
                                <div class="form-check">
                                    <input type="checkbox" name="{{ $fieldName }}" value="1" class="form-check-input" id="{{ $modalId }}_{{ $fieldName }}" @if($value) checked @endif>
                                    <label class="form-check-label" for="{{ $modalId }}_{{ $fieldName }}">{{ $field['label'] }}</label>
                                </div>
                                @isset($field['help'])<div class="form-text">{{ $field['help'] }}</div>@endisset
                                </div>
                                @continue
                            @endif
                            <label class="form-label">{{ $field['label'] }}@if($required || ($showIf && ! $showIfOptional)) <span class="text-danger">*</span>@endif</label>
                            @if($type === 'select')
                                @php
                                    $options = $field['options'] ?? ($selectOptions[$field['options_key'] ?? ''] ?? []);
                                    // "+" next to the list opens a small form on top to add a new entry (needs the master's permission).
                                    $quickAdd = isset($field['quick_add']) && $can(['wage_basis' => 'payroll_rules.manage', 'salary_treatment' => 'payroll_components.manage'][$field['quick_add']] ?? 'organization.manage') ? $field['quick_add'] : null;
                                    $multiple = ! empty($field['multiple']);
                                    $selectName = $fieldName . ($multiple ? '[]' : '');
                                    $selectedValues = $multiple ? array_map('strval', (array) $value) : [];
                                @endphp
                                <div class="{{ $quickAdd ? 'd-flex gap-2 align-items-start' : '' }}">
                                    <div class="{{ $quickAdd ? 'flex-grow-1 min-w-0' : '' }}">
                                        {{-- depends_on: only the options of the value picked in that other select (data-parent). --}}
                                        <select name="{{ $selectName }}" class="form-select js-common-select" @if($multiple) multiple @endif @if($required) required @endif @isset($field['depends_on']) data-depends-on="{{ $field['depends_on'] }}" @endisset @if(($field['options_key'] ?? '') === 'reporting_to' && collect($fields)->contains('name', 'employee_category_id')) {{ \App\Support\EmployeePicker::attributes('#' . $modalId . ' [name="employee_category_id"]') }} @elseif(in_array($field['options_key'] ?? '', ['employees', 'reporting_to'], true)) {{ \App\Support\EmployeePicker::attributes() }} @endif>
                                            @unless($multiple || ! empty($field['no_empty']))
                                                <option value="">{{ $field['placeholder'] ?? 'Select ' . strtolower($field['label']) }}</option>
                                            @endunless
                                            @foreach($options as $optionValue => $optionLabel)
                                                <option value="{{ $optionValue }}" @if($multiple ? in_array((string) $optionValue, $selectedValues, true) : (string) $value === (string) $optionValue) selected @endif @isset($field['depends_on']) data-parent="{{ (($optionParents ?? [])[$field['options_key'] ?? ''] ?? [])[$optionValue] ?? '' }}" @endisset>{{ $optionLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @if($quickAdd)
                                        <button type="button" class="btn btn-icon btn-label-primary flex-shrink-0" data-quick-add="{{ $quickAdd }}" data-quick-target="{{ $fieldName }}" title="Add a new {{ strtolower($field['label']) }}" aria-label="Add a new {{ strtolower($field['label']) }}">
                                            <i class="ti ti-plus"></i>
                                        </button>
                                    @endif
                                </div>
                            @elseif($type === 'checkboxes')
                                {{-- Several choices, sent as name[]. --}}
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach($field['options'] ?? ($selectOptions[$field['options_key'] ?? ''] ?? []) as $optionValue => $optionLabel)
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" name="{{ $fieldName }}[]" value="{{ $optionValue }}" id="{{ $modalId }}_{{ $fieldName }}_{{ $optionValue }}">
                                            <label class="form-check-label" for="{{ $modalId }}_{{ $fieldName }}_{{ $optionValue }}">{{ $optionLabel }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            @elseif($type === 'textarea')
                                <textarea name="{{ $fieldName }}" class="form-control" rows="{{ $field['rows'] ?? 3 }}"
                                    @isset($field['maxlength']) maxlength="{{ $field['maxlength'] }}" @endisset
                                    @isset($field['placeholder']) placeholder="{{ $field['placeholder'] }}" @endisset
                                    @if($required) required @endif>{{ $value }}</textarea>
                            @else
                                <input name="{{ $fieldName }}"
                                    type="{{ $type }}"
                                    @if($type === 'number') step="{{ $step }}" min="{{ $min }}" @endif
                                    @isset($field['placeholder']) placeholder="{{ $field['placeholder'] }}" @endisset
                                    @isset($field['maxlength']) maxlength="{{ $field['maxlength'] }}" @endisset
                                    @isset($field['inputmode']) inputmode="{{ $field['inputmode'] }}" @endisset
                                    @isset($field['rule']) data-rule="{{ $field['rule'] }}" @endisset
                                    @isset($field['unique']) data-unique-table="{{ $field['unique'] }}" @endisset
                                    @isset($field['max']) max="{{ $field['max'] }}" @endisset
                                    @isset($field['autocomplete']) autocomplete="off" data-autocomplete="{{ $field['autocomplete'] }}" @endisset
                                    class="form-control"
                                    value="{{ $value }}"
                                    @if($required) required @endif>
                            @endif
                            @isset($field['help'])
                                <div class="form-text" data-field-help="{{ $fieldName }}">{{ $field['help'] }}</div>
                            @endisset
                        </div>
                    @endforeach
                    <div class="col-12 text-center mt-4">
                        <button type="submit" class="btn btn-primary me-sm-3 me-1">Save</button>
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

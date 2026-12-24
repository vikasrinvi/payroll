{{-- Small form that opens on top of another form (e.g. Add Department from the employee form). --}}
<div class="modal fade quick-add-modal" id="quickAdd{{ ucfirst($type) }}Modal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false" data-quick-add-modal="{{ $type }}">
    <div class="modal-dialog modal-md modal-simple modal-dialog-centered">
        <div class="modal-content p-3 p-md-4">
            <div class="modal-body">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                <div class="text-center mb-4">
                    <h4 class="mb-1">{{ $title }}</h4>
                    <p class="text-muted small mb-0">{{ $hint }}</p>
                </div>
                <form method="POST" action="{{ $action }}" class="row g-3" data-quick-add-form="{{ $type }}" novalidate>
                    @csrf
                    <div class="col-12">
                        <div class="alert alert-danger small py-2 mb-0 d-none" data-quick-errors role="alert"></div>
                    </div>
                    @foreach($fields as $field)
                        @php
                            $type2 = $field['type'] ?? 'text';
                            $value = $field['default'] ?? '';
                        @endphp
                        <div class="{{ $type2 === 'checkboxes' ? 'col-12' : 'col-md-6' }}">
                            <label class="form-label">{{ $field['label'] }}@if(! empty($field['required'])) <span class="text-danger">*</span>@endif</label>
                            @if($type2 === 'checkboxes')
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach($field['options'] ?? [] as $optionValue => $optionLabel)
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" name="{{ $field['name'] }}[]" value="{{ $optionValue }}" id="quick_{{ $type }}_{{ $optionValue }}">
                                            <label class="form-check-label" for="quick_{{ $type }}_{{ $optionValue }}">{{ $optionLabel }}</label>
                                        </div>
                                    @endforeach
                                </div>
                                @isset($field['help'])<div class="form-text">{{ $field['help'] }}</div>@endisset
                            @elseif($type2 === 'select')
                                <select name="{{ $field['name'] }}" class="form-select">
                                    @foreach($field['options'] ?? [] as $optionValue => $optionLabel)
                                        <option value="{{ $optionValue }}" @if((string) $value === (string) $optionValue) selected @endif>{{ $optionLabel }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input name="{{ $field['name'] }}" type="{{ $type2 }}" class="form-control" value="{{ $value }}" @if(! empty($field['required'])) required @endif @isset($field['rule']) data-rule="{{ $field['rule'] }}" @endisset @isset($field['unique']) data-unique-table="{{ $field['unique'] }}" @endisset @isset($field['maxlength']) maxlength="{{ $field['maxlength'] }}" @endisset>
                            @endif
                            <div class="invalid-feedback" data-error-for="{{ $field['name'] }}"></div>
                        </div>
                    @endforeach
                    <div class="col-12 text-center mt-4">
                        <button type="submit" class="btn btn-primary me-sm-3 me-1" data-quick-save>
                            <i class="ti ti-device-floppy me-1"></i> Save &amp; use
                        </button>
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

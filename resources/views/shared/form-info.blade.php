{{--
    One (i) for a form: opens the common help popup (#pageHelpModal, like the (i) next to a page title)
    with what each field is for. public/js/form-info.js moves it beside the heading of its card or modal.
    $items: [[label, text], …]; $id: unique on the page.
--}}
@php
    $items = array_values(array_filter($items ?? [], function ($item) {
        return ! empty($item[1]);
    }));
    $id = $id ?? 'formInfo' . substr(md5(json_encode($items)), 0, 8);
@endphp
@if($items)
    <div class="form-info {{ $class ?? '' }}">
        <button type="button" class="btn btn-icon btn-sm btn-label-info rounded-pill page-help-button" data-page-help="{{ $id }}"
            title="{{ __('field_help.button') }}" aria-label="{{ __('field_help.button') }}">
            <i class="ti ti-info-circle"></i>
        </button>
        <template data-page-help-content="{{ $id }}" data-page-help-title="{{ $title ?? __('field_help.title') }}">
            <dl class="form-info-list mb-0">
                @foreach($items as [$label, $text])
                    <dt>{{ $label }}</dt>
                    <dd>{{ $text }}</dd>
                @endforeach
            </dl>
        </template>
    </div>
@endif

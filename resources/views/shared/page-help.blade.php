{{--
    (i) button next to a page title. Its guide (resources/lang/en/help.php) sits in a <template>
    and is shown in the shared #pageHelpModal (layouts.app) on click.
--}}
@php
    $guide = __('help.' . $key);
    $labels = __('help.labels');
@endphp
@if(is_array($guide))
    <button type="button" class="btn btn-icon btn-sm btn-label-info rounded-pill align-middle ms-1 page-help-button"
        data-page-help="{{ $key }}" title="{{ $labels['button'] }}" aria-label="{{ $labels['button'] }}">
        <i class="ti ti-info-circle"></i>
    </button>
    <template data-page-help-content="{{ $key }}" data-page-help-title="{{ $guide['title'] }}">
        <h6 class="page-help-heading"><i class="ti ti-target me-1"></i>{{ $labels['purpose'] }}</h6>
        <p>{{ $guide['purpose'] }}</p>
        <h6 class="page-help-heading"><i class="ti ti-list-numbers me-1"></i>{{ $labels['steps'] }}</h6>
        <ol class="ps-3">
            @foreach($guide['steps'] as $step)
                <li class="mb-1">{{ $step }}</li>
            @endforeach
        </ol>
        @if(! empty($guide['notes']))
            <h6 class="page-help-heading"><i class="ti ti-bulb me-1"></i>{{ $labels['notes'] }}</h6>
            <ul class="ps-3">
                @foreach($guide['notes'] as $note)
                    <li class="mb-1">{{ $note }}</li>
                @endforeach
            </ul>
        @endif
        <h6 class="page-help-heading"><i class="ti ti-circle-check me-1"></i>{{ $labels['result'] }}</h6>
        <p class="mb-0">{{ $guide['result'] }}</p>
    </template>
@endif

{{-- Revert the month's attendance (not after its salary is transferred); public/js/quick-attendance.js follows the Employee Category filter. --}}
{{-- Numbers come from App\View\Composers\RevertMonthComposer. --}}
@if($canRevert)
    @php
        $picked = $revertPicked;
        $count = $revertCount;
        $done = $revertDone;
        $monthName = $revertMonthName;
    @endphp
    <form method="POST" action="{{ route('attendance.revert-month') }}" data-ajax-form data-month-revert
          data-counts="{{ json_encode($revert) }}"
          data-confirm-title="{{ __('messages.attendance.revert_title', ['month' => $monthName]) }}"
          data-confirm="{{ __('messages.attendance.revert_confirm', ['count' => $count, 'month' => $monthName]) }}"
          data-confirm-template="{{ __('messages.attendance.revert_confirm', ['count' => '__count__', 'month' => $monthName]) }}"
          data-confirm-button="{{ __('messages.attendance.revert_button_confirm') }}" data-confirm-irreversible>
        @csrf
        <input type="hidden" name="month" value="{{ $selectedMonth }}">
        <input type="hidden" name="back" value="{{ $back }}">
        @foreach($picked as $key)
            <input type="hidden" name="cat[]" value="{{ $key }}" data-revert-cat>
        @endforeach
        <button type="submit" class="btn btn-label-warning text-nowrap @if(! $count && $done) d-none @endif" data-revert-button @if(! $count) disabled @endif
                title="{{ __('messages.attendance.revert_help') }}">
            <i class="ti ti-arrow-back-up me-1"></i> {{ __('messages.attendance.revert_button') }} (<span data-revert-count>{{ $count }}</span>)
        </button>
        <span class="badge bg-label-success @if($count || ! $done) d-none @endif" data-revert-done title="{{ __('messages.attendance.revert_done_help') }}">
            <i class="ti ti-lock-check me-1"></i> {{ __('messages.attendance.revert_transferred') }}
        </span>
    </form>
@endif

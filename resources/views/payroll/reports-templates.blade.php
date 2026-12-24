@if($templates->isNotEmpty())
    <div class="d-flex flex-wrap align-items-center gap-2">
        <strong class="small text-muted me-1"><i class="ti ti-bookmark me-1"></i>Saved reports:</strong>
        @foreach($templates as $template)
            @php $isActive = optional($activeTemplate ?? null)->id === $template->id; @endphp
            <span class="saved-report-chip {{ $isActive ? 'is-active' : '' }}">
                <a href="{{ route('payroll-reports.index', ['template' => $template->id]) }}" data-ajax-link @if($isActive) aria-current="true" @endif title="{{ __('reports.saved_report_by', ['name' => optional($template->creator)->name ?: __('reports.someone')]) }} · {{ $template->created_at->format('d M Y') }}">
                    @if($isActive)<i class="ti ti-check me-1"></i>@endif
                    {{ $template->name }}
                </a>
                @if($template->canBeDeletedBy($currentUser))
                    <button type="button" class="saved-report-delete" data-report-template-delete="{{ route('payroll-reports.templates.destroy', $template) }}" data-name="{{ $template->name }}" title="Delete saved report">
                        <i class="ti ti-x"></i>
                    </button>
                @endif
            </span>
        @endforeach
    </div>
@else
    <div class="small text-muted"><i class="ti ti-bookmark me-1"></i>Build a report below and press <strong>Save this report</strong> to keep it here for next time.</div>
@endif

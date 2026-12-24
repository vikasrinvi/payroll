<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Payroll /</span> Payslips @include('shared.page-help', ['key' => 'payslips'])</h4>
    <p class="text-muted mb-0">Payslips of every salary, draft or transferred (the Status column shows which). Narrow them by <strong>employee ID range</strong>, <strong>months</strong> (one calendar: click the first month, then the last), status, department or search, then press Print: the ticked ones, or with none ticked all that match, in one PDF, with 2 or 3 payslips on one page.</p>
</div>

@permission('payslips.print')
{{-- Print choices: used by "Print ticked", "Print all matching" and each row's print button. --}}
<div class="card mb-4" data-payslip-print data-print-url="{{ route('payroll.payslips.print') }}" data-max="{{ $printConfig['max'] }}">
    @include('shared.form-info', ['class' => 'px-4 pt-3', 'items' => [['Payslips on one page', __('field_help.pages.payslips.per_page')], ['Paper', __('field_help.pages.payslips.paper')], ['Orientation', __('field_help.pages.payslips.orientation')]]])
    <div class="card-body d-flex flex-wrap align-items-end gap-3">
        <div>
            <label class="form-label small mb-1" for="payslipPerPage">Payslips on one page</label>
            <select id="payslipPerPage" class="form-select form-select-sm" data-print-option="slips_per_page"
                data-plain="{{ $printConfig['per_page'] }}" data-details="{{ $printConfig['per_page_details'] }}">
                @foreach($printConfig['per_page_options'] as $count)
                    <option value="{{ $count }}" @if($count === $printConfig['per_page']) selected @endif>{{ $count }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label small mb-1" for="payslipPaper">Paper</label>
            <select id="payslipPaper" class="form-select form-select-sm" data-print-option="paper">
                @foreach($printConfig['papers'] as $key => $paper)
                    <option value="{{ $key }}" @if($key === $printConfig['paper']) selected @endif>{{ $paper['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label small mb-1" for="payslipOrientation">Orientation</label>
            <select id="payslipOrientation" class="form-select form-select-sm" data-print-option="orientation" title="The payslips are set in the rows and columns that make them biggest on this paper">
                <option value="portrait" @if($printConfig['orientation'] === 'portrait') selected @endif>Portrait</option>
                <option value="landscape" @if($printConfig['orientation'] === 'landscape') selected @endif>Landscape</option>
            </select>
        </div>
        <div class="form-check mb-1" title="Ticked: Other and Other Expense are opened into the heads inside them. Not ticked: one line each, as usual.">
            <input class="form-check-input" type="checkbox" id="payslipDetails" value="1" data-print-check="details">
            <label class="form-check-label" for="payslipDetails">Payslip details</label>
        </div>
        <div class="ms-md-auto d-flex flex-wrap gap-2 align-items-center">
            <span class="small text-muted" data-print-ticked-label>No payslip ticked</span>
            <button type="button" class="btn btn-sm btn-label-secondary" data-print-untick disabled>Untick all</button>
            {{-- One button: the ticked payslips, or (none ticked) every payslip the search / filters below show. --}}
            <button type="button" class="btn btn-sm btn-primary" data-print title="Ticked payslips; with none ticked, every payslip that matches the search, ID range, months and filters below">
                <i class="ti ti-printer me-1"></i> <span data-print-label>Print</span>
            </button>
        </div>
    </div>
</div>
@endpermission

@include('shared.server-table', ['table' => $payslipsTable])

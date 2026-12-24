{{--
    Salary history of one employee: the whole salary after each change, and each head's own rows.
    Current first, then Upcoming, then the ended ones. Used by the Salary Master row (first 5 of
    each, with "View more") and by the employee's salary history page (all, page by page).

    $employee, $heads, $changes / $rates (rows to show: [record, state, colour]),
    $changesTotal / $ratesTotal (all rows), $moreUrl (row panel) or $changesPager / $ratesPager (page).
--}}
@php
    $canManage = $can('salary_master.manage');
    $money = function ($amount) {
        return \App\Support\Money::format((float) $amount);
    };
    $moreUrl = $moreUrl ?? null;
    $changesPager = $changesPager ?? null;
    $ratesPager = $ratesPager ?? null;
    // On the history page a change reloads that page (?from=history).
    $back = $changesPager ? ['from' => 'history'] : [];
    $shown = function ($rows, $total) {
        return 'Showing ' . count($rows) . ' of ' . $total;
    };
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <strong>Salary of {{ $employee->name }}: current, upcoming and previous</strong>
    <span class="small text-muted">{{ $shown($changes, $changesTotal) }} · one line per change</span>
</div>
<div class="table-responsive {{ $moreUrl || $changesPager ? 'mb-2' : 'mb-4' }}">
    <table class="table table-sm table-bordered align-middle mb-0 salary-history-table">
        <thead class="table-light">
            <tr>
                <th>Period</th>
                <th>Status</th>
                <th class="text-end">Gross</th>
                @foreach($heads as $head)
                    <th class="text-end text-nowrap">{{ $head->name }}@if(! $head->isAdd())<div class="small text-muted fw-normal">deduct</div>@endif</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($changes as [$change, $state, $tone])
                <tr class="{{ $state === 'Current' ? 'salary-history-current' : '' }}">
                    <td class="text-nowrap">{{ $change->effective_from->format('d M Y') }} <span class="text-muted">to {{ $change->effective_to ? $change->effective_to->format('d M Y') : 'Running' }}</span></td>
                    <td><span class="badge bg-label-{{ $tone }}">{{ $state }}</span></td>
                    <td class="text-end fw-semibold">{{ $money($change->gross_monthly) }}</td>
                    @foreach($heads as $head)
                        <td class="text-end">{{ isset($change->amounts[$head->code]) ? $money($change->amount($head->code)) : '-' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ 3 + count($heads) }}" class="text-center text-muted">No salary yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($changesPager)
    <div class="d-flex justify-content-end mb-4">{{ $changesPager->links('shared.pagination-links') }}</div>
@elseif($moreUrl && $changesTotal > count($changes))
    <div class="text-end mb-4"><a href="{{ $moreUrl }}" class="small fw-medium" data-ajax-link>View more ({{ $changesTotal }}) <i class="ti ti-arrow-right"></i></a></div>
@endif

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <strong>Head-wise history</strong>
    <span class="small text-muted">{{ $shown($rates, $ratesTotal) }} · use the pencil to correct one rate</span>
</div>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0 salary-history-table">
        <thead class="table-light">
            <tr>
                <th>Head</th>
                <th class="text-end">Amount / Rate</th>
                <th>Period</th>
                <th>Status</th>
                <th>Changed by</th>
                @if($canManage)<th class="text-end">Edit</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse($rates as [$rate, $state, $tone])
                @php
                    $record = [
                        'rate_type' => $rate->rate !== null ? 'percent' : 'amount',
                        'value' => $rate->rate !== null ? (float) $rate->rate : (float) $rate->amount,
                        'effective_from' => $rate->effective_from->format('Y-m-d'),
                        'effective_to' => optional($rate->effective_to)->format('Y-m-d'),
                    ];
                @endphp
                <tr class="{{ $state === 'Current' ? 'salary-history-current' : '' }}">
                    <td class="fw-medium">{{ $rate->head->name }}@if(! $rate->head->isAdd())<div class="small text-muted fw-normal">deduct</div>@endif</td>
                    <td class="text-end fw-medium">{{ $rate->label() }}</td>
                    <td class="text-nowrap">{{ $rate->effective_from->format('d M Y') }} <span class="text-muted">to {{ $rate->effective_to ? $rate->effective_to->format('d M Y') : 'Running' }}</span></td>
                    <td><span class="badge bg-label-{{ $tone }}">{{ $state }}</span></td>
                    @include('shared.audit-cell', ['record' => $rate])
                    @if($canManage)
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                                data-modal-id="salaryRateModal"
                                data-title="Edit {{ $rate->head->name }} of {{ $employee->name }}"
                                data-action="{{ route('salary-master.rates.update', [$rate] + $back) }}"
                                data-record='@json($record)'
                                title="Correct this rate">
                                <i class="ti ti-pencil text-primary"></i>
                            </button>
                            <form method="POST" action="{{ route('salary-master.rates.destroy', [$rate] + $back) }}" data-ajax-form class="d-inline"
                                  data-confirm="Remove {{ $rate->head->name }} {{ $rate->label() }} from {{ $rate->effective_from->format('d M Y') }}?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-icon" title="Remove this rate"><i class="text-danger ti ti-trash"></i></button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="text-center text-muted">No salary rates yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($ratesPager)
    <div class="d-flex justify-content-end mt-2">{{ $ratesPager->links('shared.pagination-links') }}</div>
@elseif($moreUrl && $ratesTotal > count($rates))
    <div class="text-end mt-2"><a href="{{ $moreUrl }}" class="small fw-medium" data-ajax-link>View more ({{ $ratesTotal }}) <i class="ti ti-arrow-right"></i></a></div>
@endif

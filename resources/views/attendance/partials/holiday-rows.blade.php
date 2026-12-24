@foreach($rows as $holiday)
    @php
        // From App\Tables\HolidaysTable::viewData().
        $categoryIds = $holidayInfo[$holiday->id]['categories'] ?? [];
        $record = [
            'holiday_date' => $holiday->type === 'weekly_off' ? '' : optional($holiday->holiday_date)->format('Y-m-d'),
            'weekday' => $holiday->type === 'weekly_off' ? (int) $holiday->holiday_date->dayOfWeek : 0,
            'name' => $holiday->name,
            'categories' => $categoryIds,
            'type' => $holiday->type,
            'status' => $holiday->status,
        ];
        $canChange = $holidayInfo[$holiday->id]['can_change'] ?? false;
        $statusClass = $holiday->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? 'success' : 'secondary';
        $typeLabel = [
            'public' => 'Public',
            'company' => 'Company',
            'restricted' => 'Restricted',
            'weekly_off' => 'Weekly off',
        ][$holiday->type] ?? ucfirst($holiday->type);
    @endphp
    <tr>
        <td data-order="{{ $holiday->type === 'weekly_off' ? '0' : optional($holiday->holiday_date)->format('Ymd') }}">
            {{ $holiday->type === 'weekly_off' ? 'Every ' . \App\Support\WeeklyOff::label($holiday->holiday_date) : optional($holiday->holiday_date)->format('d M Y') }}
        </td>
        <td><span class="fw-medium">{{ $holiday->name }}</span></td>
        <td>
            @if($categoryIds && $holiday->type !== 'weekly_off')
                <span class="badge bg-label-info">{{ $holiday->forLabel() }}</span>
            @else
                <span class="text-muted">All categories</span>
            @endif
        </td>
        <td>{{ $typeLabel }}</td>
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::statusLabel($holiday->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $holiday])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                @if(! $canChange)
                    <i class="ti ti-lock text-muted" title="{{ __('messages.holiday.not_yours') }}"></i>
                @else
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Holiday"
                    data-action="{{ route('holidays.update', $holiday) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                <form method="POST" action="{{ route('holidays.destroy', $holiday) }}" data-ajax-form data-confirm="{{ __('messages.confirm.inactive_holiday') }}" data-confirm-title="{{ __('messages.confirm_titles.inactive_holiday') }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-icon" title="Delete">
                        <i class="text-danger ti ti-trash"></i>
                    </button>
                </form>
                @endif
            </td>
        @endif
    </tr>
@endforeach

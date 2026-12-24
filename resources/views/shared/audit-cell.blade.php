{{-- Who added / last changed this row. Only users are shown: imports and automatic changes leave it empty. --}}
@php
    $auditTime = function ($date) {
        return $date ? $date->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '';
    };
    $addedBy = $record->auditName('creator');
    $changedBy = $record->auditName('updater');
    $wasChanged = $record->updated_at && $record->created_at && $record->updated_at->gt($record->created_at);
@endphp
<td class="audit-cell small">
    @if($addedBy !== '')
        <div class="text-nowrap" title="Added by {{ $addedBy }} on {{ $auditTime($record->created_at) }}">
            <span class="text-muted">Added</span> {{ $addedBy }}
            <div class="text-muted">{{ $auditTime($record->created_at) }}</div>
        </div>
    @endif
    @if($changedBy !== '' && $wasChanged)
        <div class="text-nowrap {{ $addedBy !== '' ? 'mt-1' : '' }}" title="Last changed by {{ $changedBy }} on {{ $auditTime($record->updated_at) }}">
            <span class="text-muted">Changed</span> {{ $changedBy }}
            <div class="text-muted">{{ $auditTime($record->updated_at) }}</div>
        </div>
    @endif
</td>

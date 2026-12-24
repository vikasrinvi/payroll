{{-- One amount line of the payslip: name, an optional note in brackets, the amount; with $details, the heads inside it. --}}
<div class="keka-line"><span>{{ $entry['name'] }}@if(! empty($entry['note'])) <small>({{ $entry['note'] }})</small> @endif</span><strong>{{ $money($entry['amount']) }}</strong></div>
@if(($details ?? false) && ! empty($entry['parts']))
    @foreach($entry['parts'] as $part)
        <div class="keka-line keka-line-part"><span>{{ $part['name'] }}</span><strong>{{ $money($part['amount']) }}</strong></div>
    @endforeach
@endif

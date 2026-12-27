<x-mail::message>
# Your estimate is ready

Hello {{ $jobCard->customer->name }},

We have looked at your {{ $jobCard->vehicle->make }} {{ $jobCard->vehicle->model }}
({{ $jobCard->vehicle->registration }}). This is the work we recommend.

@if (filled($jobCard->estimate_summary))
{{ $jobCard->estimate_summary }}

@endif
@if ($jobCard->inspection?->isComplete() && $jobCard->inspection->findings()->isNotEmpty())
We checked {{ $jobCard->inspection->items->count() }} points on the vehicle and {{ $jobCard->inspection->findings()->count() }} need attention.
The link below shows what we found, with photos.

@endif
<x-mail::table>
| Work | Qty | Price |
|:-----|----:|------:|
@foreach ($jobCard->items as $item)
| {{ $item->description }} | {{ $item->quantity + 0 }} | {{ App\Support\Money::format($item->total) }} |
@endforeach
| **Total** | | **{{ App\Support\Money::format($jobCard->items->sum->total) }}** |
</x-mail::table>

@if (config('garage.tax_rate') > 0)
Prices {{ config('garage.tax_inclusive') ? 'include' : 'do not include' }} {{ config('garage.tax_label') }} at {{ config('garage.tax_rate') + 0 }}%.

@endif
Tell us which items to go ahead with. You can approve or decline each one.

<x-mail::button :url="$url">
Review the estimate
</x-mail::button>

These prices hold until {{ $validUntil->format('j F Y') }}. If you would rather talk it
through, reply to this email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }}.

{{ config('garage.name') }}
</x-mail::message>

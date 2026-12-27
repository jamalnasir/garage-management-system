<x-mail::message>
# Invoice {{ $invoice->number }}

Hello {{ $invoice->customer->name }},

Thank you for bringing your {{ $invoice->jobCard->vehicle->make }} {{ $invoice->jobCard->vehicle->model }}
({{ $invoice->jobCard->vehicle->registration }}) to us. Your invoice is attached as a PDF.

<x-mail::table>
| | |
|:--|--:|
| Invoice total | {{ App\Support\Money::format($invoice->total) }} |
| Paid so far | {{ App\Support\Money::format($invoice->amountPaid()) }} |
| **Balance due** | **{{ App\Support\Money::format($invoice->balance()) }}** |
</x-mail::table>

<x-mail::button :url="$url">
{{ $canPayOnline && ! $invoice->isPaid() ? 'View and pay online' : 'View the invoice' }}
</x-mail::button>

@if ($invoice->isPaid())
This invoice is paid in full. Nothing more is owed.
@else
{{ $invoice->due_on && ! $invoice->due_on->isSameDay($invoice->issued_at) ? 'Payment is due by '.$invoice->due_on->format('j F Y').'.' : 'Please settle the balance when you collect the vehicle.' }}
@endif

{{ config('garage.name') }}
</x-mail::message>

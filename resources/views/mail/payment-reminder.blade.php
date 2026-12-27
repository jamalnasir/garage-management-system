<x-mail::message>
# Invoice {{ $invoice->number }} is still unpaid

Hello {{ $invoice->customer->name }},

This is a reminder that invoice {{ $invoice->number }}{{ $invoice->kind === App\Models\Invoice::INSURER && $invoice->claim_number ? ' for claim '.$invoice->claim_number : '' }},
for work on {{ $invoice->jobCard->vehicle->make }} {{ $invoice->jobCard->vehicle->model }} ({{ $invoice->jobCard->vehicle->registration }}),
has a balance to pay. It was due on {{ $invoice->due_on->format('j F Y') }}.

<x-mail::table>
| | |
|:--|--:|
| Invoice total | {{ App\Support\Money::format($invoice->amountDue()) }} |
| Paid so far | {{ App\Support\Money::format($invoice->amountPaid()) }} |
| **Balance due** | **{{ App\Support\Money::format($invoice->balance()) }}** |
</x-mail::table>

<x-mail::button :url="$url">
{{ $canPayOnline ? 'View and pay online' : 'View the invoice' }}
</x-mail::button>

The invoice is attached as a PDF. If you have paid in the last few days, thank you, and please
ignore this message. If something about the invoice is not right, reply to this email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }}.

{{ config('garage.name') }}
</x-mail::message>

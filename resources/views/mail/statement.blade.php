<x-mail::message>
# Your statement

Hello {{ $customer->name }},

Your statement from {{ config('garage.name') }} is attached. It lists the invoices that still have a balance.

<x-mail::table>
| | |
|:--|--:|
| Invoices with a balance | {{ $statement->invoices->count() }} |
@if ($statement->overdue() > 0)
| Overdue | {{ App\Support\Money::format($statement->overdue()) }} |
@endif
| **Total owed** | **{{ App\Support\Money::format($statement->total()) }}** |
</x-mail::table>

If you have already paid, thank you, and please ignore this message. To query an invoice, reply to this
email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }}.

{{ config('garage.name') }}
</x-mail::message>

<x-mail::message>
# {{ $reminder ? 'See you tomorrow' : 'Your booking is confirmed' }}

Hello {{ $appointment->customer->name }},

@if ($reminder)
This is a reminder that we are expecting your {{ $appointment->vehicle->make }} {{ $appointment->vehicle->model }}
({{ $appointment->vehicle->registration }}) tomorrow.
@else
We have booked your {{ $appointment->vehicle->make }} {{ $appointment->vehicle->model }}
({{ $appointment->vehicle->registration }}) in.
@endif

<x-mail::panel>
**{{ $appointment->scheduled_at->format('l j F Y') }} at {{ $appointment->scheduled_at->format('H:i') }}**<br>
{{ $appointment->reason }}
</x-mail::panel>

If you need to change the time, reply to this email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }}.

{{ config('garage.name') }}@if (config('garage.address'))<br>
{{ config('garage.address') }}
@endif
</x-mail::message>

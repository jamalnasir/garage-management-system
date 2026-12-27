<x-mail::message>
# Time for a service

Hello {{ $vehicle->customer->name }},

Your {{ $vehicle->make }} {{ $vehicle->model }} ({{ $vehicle->registration }})
@if ($vehicle->next_service_on->isPast())
was due for its next service on {{ $vehicle->next_service_on->format('j F Y') }}.
@else
is due for its next service around {{ $vehicle->next_service_on->format('j F Y') }}.
@endif

Regular servicing keeps small problems from turning into expensive ones. To book a time,
reply to this email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }}.

{{ config('garage.name') }}
</x-mail::message>

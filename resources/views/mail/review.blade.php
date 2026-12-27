<x-mail::message>
# How did we do?

Hello {{ $jobCard->customer->name }},

Thank you for bringing your {{ $jobCard->vehicle->make }} {{ $jobCard->vehicle->model }} to us.
If you were happy with the work, a short review helps other drivers find us.

<x-mail::button :url="config('garage.review_url')">
Leave a review
</x-mail::button>

If something was not right, please reply to this email{{ config('garage.phone') ? ' or call '.config('garage.phone') : '' }} so we can fix it.

{{ config('garage.name') }}
</x-mail::message>

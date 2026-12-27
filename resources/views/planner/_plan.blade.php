{{-- Where, when and by whom one job is done. $job, $bays, $technicians, $day.
     In a list of many jobs pass 'bare' so the four labels are not repeated on every row. --}}
@php
    $suggestedStart = $job->planned_start ?? $day->setTimeFromTimeString(config('garage.booking_opens'));
    $labels = ($bare ?? false) ? 'sr-only' : 'field-label';
    $suggestedHours = $job->planned_hours ?? ($job->estimatedHours() ?: null);
@endphp

<form method="POST" action="{{ route('job-cards.plan', $job) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_13rem_6rem_auto] lg:items-end">
    @csrf
    @method('PATCH')

    <div>
        <label for="bay-{{ $job->id }}" class="{{ $labels }}">Bay</label>
        <select id="bay-{{ $job->id }}" name="bay_id" class="input py-1.5">
            <option value="">No bay</option>
            @foreach ($bays as $bay)
                <option value="{{ $bay->id }}" @selected($job->bay_id === $bay->id)>{{ $bay->name }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="technician-{{ $job->id }}" class="{{ $labels }}">Technician</label>
        <select id="technician-{{ $job->id }}" name="technician_id" class="input py-1.5">
            <option value="">Unassigned</option>
            @foreach ($technicians as $technician)
                <option value="{{ $technician->id }}" @selected($job->technician_id === $technician->id)>{{ $technician->name }}</option>
            @endforeach
            @if ($job->technician && ! $technicians->contains($job->technician))
                <option value="{{ $job->technician->id }}" selected>{{ $job->technician->name }}</option>
            @endif
        </select>
    </div>

    <div>
        <label for="start-{{ $job->id }}" class="{{ $labels }}">Start</label>
        <input id="start-{{ $job->id }}" name="planned_start" type="datetime-local" step="900" value="{{ $suggestedStart->format('Y-m-d\TH:i') }}" class="input py-1.5">
    </div>

    <div>
        <label for="hours-{{ $job->id }}" class="{{ $labels }}">Hours</label>
        <input id="hours-{{ $job->id }}" name="planned_hours" type="number" step="0.25" min="0.25" value="{{ $suggestedHours }}" class="input py-1.5" placeholder="Hours">
    </div>

    <button class="btn btn-plain">{{ $job->planned_start ? 'Save' : 'Plan' }}</button>
</form>

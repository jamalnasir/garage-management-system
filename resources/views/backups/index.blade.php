<x-layout.app title="Backups">
    <x-slot:actions>
        <form method="POST" action="{{ route('backups.store') }}">
            @csrf
            <button class="btn btn-primary">Back up now</button>
        </form>
    </x-slot:actions>

    <p class="mb-4 max-w-[75ch] text-ink-soft">
        A backup is made every night at 02:00 and kept for {{ $keepDays }} days. They are stored on this server, so download one regularly and keep it somewhere else: a backup on the same disk does not survive the disk failing.
    </p>

    <div class="sheet overflow-x-auto">
        @if ($backups->isEmpty())
            <p class="p-6 text-ink-soft">No backups yet. Make the first one now.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Made</th>
                        <th>Contains</th>
                        <th class="amount">Size</th>
                        <th><span class="sr-only">Download</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($backups as $backup)
                        <tr>
                            <td class="whitespace-nowrap">{{ Illuminate\Support\Carbon::createFromTimestamp($backup['made'], config('app.timezone'))->format('j M Y, H:i') }}</td>
                            <td>
                                {{ $backup['kind'] }}
                                <span class="block font-mono text-sm text-ink-soft">{{ $backup['name'] }}</span>
                            </td>
                            <td class="amount">{{ App\Support\Backup::size($backup['size']) }}</td>
                            <td class="text-right"><a href="{{ route('backups.show', $backup['name']) }}" class="link">Download</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <p class="mt-4 max-w-[75ch] text-sm text-ink-soft">
        Backups hold customer details, so treat the files as confidential. Putting one back is done from the server's command line; the steps are in the README under "Backups".
    </p>
</x-layout.app>

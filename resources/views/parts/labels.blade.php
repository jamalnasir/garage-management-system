<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Part labels | {{ config('garage.name') }}</title>
    <style>
        @page { margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 16px; font-family: Barlow, 'Segoe UI', Arial, sans-serif; color: #17212b; background: #eceef0; }
        .bar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 16px; font-size: 15px; }
        .bar button { font: inherit; font-weight: 500; padding: 8px 14px; border: 0; border-radius: 6px; background: #0e5a66; color: #fff; cursor: pointer; }
        .labels { display: grid; grid-template-columns: repeat(auto-fill, 62mm); gap: 3mm; }
        .label { width: 62mm; height: 30mm; padding: 2mm 3mm; background: #fff; border: 1px dashed #b8c0c8; overflow: hidden; break-inside: avoid; display: flex; flex-direction: column; }
        .name { font-size: 9.5pt; font-weight: 600; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
        .meta { font-size: 7.5pt; color: #526070; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .code { margin-top: auto; }
        .code svg { display: block; width: 100%; height: 9mm; }
        .digits { font-size: 7.5pt; letter-spacing: 0.4pt; text-align: center; }
        @media print {
            body { padding: 0; background: #fff; }
            .bar { display: none; }
            .label { border-color: transparent; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.print()">Print</button>
        <span>
            {{ $parts->count() }} {{ Str::plural('label', $parts->count()) }}, 62 × 30 mm each.
            Print at 100% scale on label sheets or plain paper.
        </span>
    </div>

    @if ($parts->isEmpty())
        <p>No parts match, so there is nothing to print.</p>
    @endif

    <div class="labels">
        @foreach ($parts as $part)
            <div class="label">
                <div class="name">{{ $part->name }}</div>
                <div class="meta">{{ collect([$part->sku, $part->location])->filter()->implode(', ') }}</div>
                <div class="code">
                    @if ($barcode = App\Support\Barcode::svg($part->labelCode()))
                        {!! $barcode !!}
                    @endif
                    <div class="digits">{{ $part->labelCode() }}</div>
                </div>
            </div>
        @endforeach
    </div>
</body>
</html>

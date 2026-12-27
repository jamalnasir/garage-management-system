<table class="head">
    <tr>
        <td>
            @if ($logo = App\Support\Logo::dataUri())
                <img src="{{ $logo }}" alt="" style="max-height: 18mm; max-width: 60mm; margin-bottom: 3mm;"><br>
            @endif
            <h1>{{ config('garage.name') }}</h1>
            @if (config('garage.address'))
                <div class="muted">{{ config('garage.address') }}</div>
            @endif
            @if (config('garage.phone'))
                <div class="muted">{{ config('garage.phone') }}</div>
            @endif
            @if (config('garage.tax_number'))
                <div class="muted">{{ config('garage.tax_label') }} registration {{ config('garage.tax_number') }}</div>
            @endif
        </td>
        <td class="right">
            <div class="label">{{ $kind }}</div>
            <div style="font-size: 14pt; font-weight: bold;">{{ $reference }}</div>
            <div class="muted">{{ $date->format('j F Y') }}</div>
        </td>
    </tr>
</table>

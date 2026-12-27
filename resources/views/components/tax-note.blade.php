@if (config('garage.tax_rate') > 0)
    <p {{ $attributes->class('text-sm text-ink-soft') }}>
        Prices {{ config('garage.tax_inclusive') ? 'include' : 'do not include' }} {{ config('garage.tax_label') }} at {{ config('garage.tax_rate') + 0 }}%.
    </p>
@endif

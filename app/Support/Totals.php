<?php

namespace App\Support;

/**
 * Subtotal, tax and total for a set of priced lines, worked out the same
 * way for an estimate, a proforma and the invoice that follows.
 */
final readonly class Totals
{
    private function __construct(
        public int $subtotal,
        public int $discount,
        public int $taxable,
        public int $tax,
        public int $total,
        public float $rate,
        public bool $inclusive,
    ) {}

    /**
     * @param  iterable<int, object{total: int, taxable: bool}>  $lines
     */
    public static function of(iterable $lines, int $discount = 0): self
    {
        $lines = collect($lines);

        $subtotal = (int) $lines->sum->total;
        $discount = min($discount, $subtotal);
        $rate = (float) config('garage.tax_rate');
        $inclusive = (bool) config('garage.tax_inclusive');

        // The discount is spread across taxable and exempt lines in
        // proportion, so it reduces the tax by the right amount.
        $taxableLines = (int) $lines->where('taxable', true)->sum->total;
        $taxable = $subtotal > 0 ? $taxableLines - (int) round($discount * $taxableLines / $subtotal) : 0;

        $tax = $inclusive
            ? (int) round($taxable * $rate / (100 + $rate))
            : (int) round($taxable * $rate / 100);

        return new self(
            subtotal: $subtotal,
            discount: $discount,
            taxable: $inclusive ? $taxable - $tax : $taxable,
            tax: $tax,
            total: $subtotal - $discount + ($inclusive ? 0 : $tax),
            rate: $rate,
            inclusive: $inclusive,
        );
    }
}

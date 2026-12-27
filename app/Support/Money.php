<?php

namespace App\Support;

use Illuminate\Support\Number;

/**
 * Amounts are integers in the currency's minor unit everywhere except at
 * the edges: form input and display.
 */
class Money
{
    public static function fromInput(string|int|float|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function toInput(?int $amount): string
    {
        return $amount === null ? '' : number_format($amount / 100, 2, '.', '');
    }

    public static function format(int $amount): string
    {
        return Number::currency($amount / 100, in: config('garage.currency'), locale: config('app.locale'));
    }
}

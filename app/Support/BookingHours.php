<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * When the public booking page accepts appointments: the garage's opening
 * hours and the days it is closed, as set by the owner.
 */
class BookingHours
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public const DAYS_AHEAD = 30;

    /**
     * ISO weekday numbers the garage is closed on.
     *
     * @return list<int>
     */
    public static function closedDays(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) config('garage.booking_closed_days')))));
    }

    /**
     * Start times offered, one per hour, the last an hour before closing.
     *
     * @return list<string>
     */
    public static function times(): array
    {
        $opens = (int) substr((string) config('garage.booking_opens'), 0, 2);
        $closes = (int) substr((string) config('garage.booking_closes'), 0, 2);

        return array_map(fn (int $hour) => sprintf('%02d:00', $hour), $closes > $opens ? range($opens, $closes - 1) : []);
    }

    public static function firstDate(): CarbonImmutable
    {
        return CarbonImmutable::tomorrow();
    }

    public static function lastDate(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(self::DAYS_AHEAD);
    }

    public static function accepts(CarbonImmutable $when): bool
    {
        return $when->betweenIncluded(self::firstDate(), self::lastDate()->endOfDay())
            && ! in_array($when->dayOfWeekIso, self::closedDays(), true)
            && in_array($when->format('H:i'), self::times(), true);
    }
}

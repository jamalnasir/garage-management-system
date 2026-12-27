<?php

namespace App\Support;

/**
 * The garage's two checklists. The owner edits them on the Settings page
 * as plain text, one point per line.
 */
class Checklist
{
    /**
     * @return list<string>
     */
    public static function inspection(): array
    {
        return self::lines(config('garage.inspection_items'));
    }

    /**
     * @return list<string>
     */
    public static function quality(): array
    {
        return self::lines(config('garage.quality_items'));
    }

    /**
     * @return list<string>
     */
    public static function lines(?string $text): array
    {
        return collect(preg_split('/\R/', (string) $text))
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}

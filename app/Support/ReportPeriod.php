<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * The span of days a report covers, chosen from a preset or two dates.
 */
class ReportPeriod
{
    public const PRESETS = [
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'last_month' => 'Last month',
        'year' => 'This year',
    ];

    private const LONGEST_IN_DAYS = 366;

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?string $preset = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $from = rescue(fn () => $request->filled('from') ? CarbonImmutable::parse($request->input('from')) : null, report: false);
        $to = rescue(fn () => $request->filled('to') ? CarbonImmutable::parse($request->input('to')) : null, report: false);

        if ($from && $to) {
            [$from, $to] = $from->greaterThan($to) ? [$to, $from] : [$from, $to];

            if ($from->diffInDays($to) > self::LONGEST_IN_DAYS) {
                $from = $to->subDays(self::LONGEST_IN_DAYS);
            }

            return new self($from->startOfDay(), $to->endOfDay());
        }

        return self::preset($request->string('period')->value());
    }

    public static function preset(string $preset): self
    {
        $now = CarbonImmutable::now();

        [$from, $to] = match ($preset) {
            'today' => [$now, $now],
            'week' => [$now->startOfWeek(), $now],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'year' => [$now->startOfYear(), $now],
            default => [$now->startOfMonth(), $now],
        };

        return new self(
            $from->startOfDay(),
            $to->endOfDay(),
            array_key_exists($preset, self::PRESETS) ? $preset : 'month',
        );
    }

    /**
     * The stretch of the same length that ended just before this one,
     * for "compared with the period before" figures.
     */
    public function previous(): self
    {
        $days = (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;

        return new self(
            $this->from->subDays($days)->startOfDay(),
            $this->from->subDay()->endOfDay(),
        );
    }

    public function days(): int
    {
        return (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
    }

    public function label(): string
    {
        if ($this->from->isSameDay($this->to)) {
            return $this->from->format('j F Y');
        }

        return $this->from->format('j M Y').' to '.$this->to->format('j M Y');
    }

    /**
     * Long periods are charted by month so the bars stay readable.
     */
    public function chartsByMonth(): bool
    {
        return $this->from->diffInDays($this->to) > 62;
    }

    /**
     * Every day or month in the period, keyed the way amounts are grouped,
     * so quiet days still appear with a zero.
     *
     * @return array<string, string> key => label
     */
    public function buckets(): array
    {
        $byMonth = $this->chartsByMonth();
        $buckets = [];

        // Months are stepped from the 1st: stepping from the 31st would skip February.
        $start = $byMonth ? $this->from->startOfMonth() : $this->from->startOfDay();

        foreach (CarbonPeriod::create($start, $byMonth ? '1 month' : '1 day', $this->to) as $date) {
            $buckets[$this->bucketKey($date)] = $date->format($byMonth ? 'M Y' : 'D j M');
        }

        $buckets[$this->bucketKey($this->to)] ??= $this->to->format($byMonth ? 'M Y' : 'D j M');

        return $buckets;
    }

    public function bucketKey(\DateTimeInterface $date): string
    {
        return $date->format($this->chartsByMonth() ? 'Y-m' : 'Y-m-d');
    }
}

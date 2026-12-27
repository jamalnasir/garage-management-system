<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The estimate as it stood each time it was sent to the customer. The
 * lines are copied, so an earlier version can still be read after the
 * job card has moved on.
 */
class EstimateRevision extends Model
{
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'valid_until' => 'date',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function isExpired(): bool
    {
        return $this->valid_until->isBefore(today());
    }

    /**
     * Keep a record of the estimate being sent. Sending the same lines
     * again renews the latest version; changed lines start a new one.
     */
    public static function record(JobCard $jobCard, string $sentTo, ?User $by = null): self
    {
        $lines = self::snapshot($jobCard);
        $latest = $jobCard->latestEstimate()->first();

        $revision = $latest?->matches($jobCard) ? $latest : new self;

        if (! $revision->exists) {
            $revision->jobCard()->associate($jobCard);
            $revision->number = ($latest->number ?? 0) + 1;
            $revision->lines = $lines;
            $revision->total = (int) array_sum(array_column($lines, 'total'));
        }

        $revision->sentBy()->associate($by);
        $revision->sent_to = $sentTo;
        $revision->valid_until = today()->addDays((int) config('garage.estimate_valid_days'));
        $revision->save();

        return $revision;
    }

    /**
     * Whether the job's estimate still reads as it did when this was sent.
     */
    public function matches(JobCard $jobCard): bool
    {
        return self::fingerprint($this->lines) === self::fingerprint(self::snapshot($jobCard));
    }

    /**
     * Stored lines come back with whole quantities as integers and, on
     * some databases, their keys in another order, so they are compared
     * in one fixed form.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    private static function fingerprint(array $lines): string
    {
        return json_encode(array_map(fn (array $line) => [
            (string) $line['description'],
            (string) $line['kind'],
            round((float) $line['quantity'], 2),
            (int) $line['unit_price'],
            (int) $line['total'],
        ], array_values($lines)), JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return list<array{description: string, kind: string, quantity: float, unit_price: int, total: int}>
     */
    public static function snapshot(JobCard $jobCard): array
    {
        return $jobCard->items->map(fn (JobCardItem $item) => [
            'description' => $item->description,
            'kind' => $item->kind->label(),
            'quantity' => (float) $item->quantity,
            'unit_price' => (int) $item->unit_price,
            'total' => $item->total,
        ])->values()->all();
    }
}

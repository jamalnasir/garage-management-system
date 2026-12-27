<?php

namespace App\Models;

use App\Enums\Rating;
use App\Support\Checklist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Inspection extends Model
{
    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class)->orderBy('position');
    }

    /**
     * Start an inspection from the garage's current checklist. The points
     * are copied, so editing the checklist later leaves old reports alone.
     */
    public static function startFor(JobCard $jobCard, ?User $by = null): self
    {
        $inspection = new self;
        $inspection->jobCard()->associate($jobCard);
        $inspection->inspectedBy()->associate($by);
        $inspection->save();

        $inspection->items()->createMany(
            collect(Checklist::inspection())
                ->map(fn (string $label, int $i) => ['label' => $label, 'position' => $i + 1])
                ->all(),
        );

        return $inspection;
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * How many points got each rating, for the summary line.
     *
     * @return Collection<string, int>
     */
    public function tally(): Collection
    {
        return collect(Rating::cases())->mapWithKeys(fn (Rating $rating) => [
            $rating->value => $this->items->where('rating', $rating)->count(),
        ]);
    }

    /**
     * The points a customer needs to hear about, worst first.
     *
     * @return Collection<int, InspectionItem>
     */
    public function findings(): Collection
    {
        return $this->items
            ->whereIn('rating', [Rating::Critical, Rating::Attention])
            ->sortBy(fn (InspectionItem $item) => $item->rating === Rating::Critical ? 0 : 1)
            ->values();
    }
}

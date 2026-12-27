<?php

namespace App\Models;

use App\Enums\ItemKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Several services sold together for one labour price, such as a full
 * service. Parts are charged on top at their usual prices.
 */
#[Fillable(['name', 'description', 'price', 'is_active'])]
class Package extends Model
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->orderBy('name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * What the labour would cost if each service were bought on its own.
     */
    public function usualPrice(): int
    {
        return (int) $this->services->sum('price');
    }

    public function discount(): int
    {
        return max(0, $this->usualPrice() - $this->price);
    }

    /**
     * Selling price of the parts its services normally use.
     */
    public function partsPrice(): int
    {
        return (int) $this->services->sum(fn (Service $service) => $service->total() - $service->price);
    }

    /**
     * Put the package on a job's estimate. Each service keeps its own
     * labour line so hours and approvals still work line by line; the
     * package price is shared between them in proportion to their usual
     * prices, with any rounding left on the last line.
     */
    public function addTo(JobCard $jobCard): void
    {
        $this->loadMissing('services.parts');

        $usual = $this->usualPrice();
        $count = $this->services->count();
        $left = $this->price;

        DB::transaction(function () use ($jobCard, $usual, $count, &$left) {
            foreach ($this->services->values() as $index => $service) {
                $share = $index === $count - 1
                    ? $left
                    : (int) round($usual > 0 ? $this->price * $service->price / $usual : $this->price / $count);

                $left -= $share;

                $jobCard->items()->create([
                    'kind' => ItemKind::Labour,
                    'service_id' => $service->id,
                    'description' => "{$service->name} ({$this->name})",
                    'quantity' => 1,
                    'hours' => $service->hours ?: null,
                    'unit_price' => $share,
                    'taxable' => $service->taxable,
                ]);

                foreach ($service->parts as $part) {
                    $jobCard->items()->create([
                        'kind' => ItemKind::Part,
                        'service_id' => $service->id,
                        'part_id' => $part->id,
                        'description' => $part->name,
                        'quantity' => (float) $part->pivot->quantity,
                        'unit_price' => $part->sell_price,
                        'taxable' => $service->taxable,
                    ]);
                }
            }
        });
    }
}

<?php

namespace App\Models;

use App\Enums\ItemKind;
use App\Models\Concerns\Audited;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A job the garage does often, priced once: the labour charge, the hours
 * it is sold as, and the parts it normally uses.
 */
#[Fillable(['name', 'category', 'hours', 'price', 'warranty_months', 'taxable', 'is_active'])]
class Service extends Model
{
    use Audited;

    public function auditLabel(): string
    {
        return "Service: {$this->name}";
    }

    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected $attributes = [
        'hours' => 0,
        'taxable' => true,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'hours' => 'float',
            'taxable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(Part::class)->withPivot('quantity')->orderBy('name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Added from the starter list and not priced yet.
     */
    public function needsPrice(): bool
    {
        return ! $this->is_active && $this->price === 0;
    }

    /**
     * @return Collection<int, string>
     */
    public static function categories(): Collection
    {
        return static::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
    }

    /**
     * Services under their category, in alphabetical order, with those
     * that have no category last.
     *
     * @param  iterable<int, self>  $services
     * @return Collection<string, Collection<int, self>>
     */
    public static function grouped(iterable $services): Collection
    {
        return collect($services)
            ->groupBy(fn (self $service) => $service->category ?? '')
            ->sortBy(fn ($group, string $category) => $category === '' ? "\u{10FFFF}" : mb_strtolower($category));
    }

    /**
     * Labour plus the selling price of its parts, before tax.
     */
    public function total(): int
    {
        return $this->price + (int) $this->parts->sum(fn (Part $part) => round($part->pivot->quantity * $part->sell_price));
    }

    /**
     * Put this service on a job's estimate: one labour line, and a
     * stock-linked line for each of its parts at today's selling price.
     */
    public function addTo(JobCard $jobCard): void
    {
        DB::transaction(function () use ($jobCard) {
            $jobCard->items()->create([
                'kind' => ItemKind::Labour,
                'service_id' => $this->id,
                'description' => $this->name,
                'quantity' => 1,
                'hours' => $this->hours ?: null,
                'unit_price' => $this->price,
                'taxable' => $this->taxable,
            ]);

            foreach ($this->parts as $part) {
                $jobCard->items()->create([
                    'kind' => ItemKind::Part,
                    'service_id' => $this->id,
                    'part_id' => $part->id,
                    'description' => $part->name,
                    'quantity' => (float) $part->pivot->quantity,
                    'unit_price' => $part->sell_price,
                    'taxable' => $this->taxable,
                ]);
            }
        });
    }
}

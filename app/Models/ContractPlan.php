<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A maintenance contract the garage offers: a price, how long it runs,
 * and how many times each service can be used in that time.
 */
#[Fillable(['name', 'description', 'price', 'months', 'covers_parts', 'taxable', 'is_active'])]
class ContractPlan extends Model
{
    protected $attributes = [
        'covers_parts' => false,
        'taxable' => true,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'covers_parts' => 'boolean',
            'taxable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)->withPivot('quantity')->orderBy('name');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * What the visits would cost one by one: labour, and parts too when
     * the plan covers them.
     */
    public function usualPrice(): int
    {
        return (int) $this->services->sum(fn (Service $service) => $service->pivot->quantity
            * ($this->covers_parts ? $service->total() : $service->price));
    }
}

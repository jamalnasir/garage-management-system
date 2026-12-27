<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One service a contract covers, and how many of its uses are gone.
 */
#[Fillable(['service_id', 'name', 'quantity'])]
class ContractService extends Model
{
    protected $attributes = [
        'used' => 0,
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(JobCardItem::class);
    }

    public function remaining(): int
    {
        return max(0, $this->quantity - $this->used);
    }
}

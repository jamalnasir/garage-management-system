<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['part_id', 'quantity', 'unit_cost'])]
class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $attributes = [
        'returned' => 0,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'returned' => 'float',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    /**
     * How many of this line could still go back to the supplier.
     */
    public function returnable(): float
    {
        return round($this->quantity - $this->returned, 2);
    }

    protected function total(): Attribute
    {
        return Attribute::make(
            get: fn () => (int) round($this->quantity * $this->unit_cost),
        );
    }
}

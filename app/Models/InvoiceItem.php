<?php

namespace App\Models;

use App\Enums\ItemKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_id', 'kind', 'description', 'quantity', 'hours', 'unit_price', 'total', 'cost', 'taxable', 'warranty_until'])]
class InvoiceItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
            'quantity' => 'float',
            'hours' => 'float',
            'taxable' => 'boolean',
            'warranty_until' => 'date',
        ];
    }

    public function isUnderWarranty(): bool
    {
        return $this->warranty_until !== null && ! $this->warranty_until->isBefore(today());
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

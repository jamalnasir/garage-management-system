<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\Audited;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money paid to a supplier against one delivery's bill.
 */
#[Fillable(['amount', 'method', 'reference', 'paid_on'])]
class SupplierPayment extends Model
{
    use Audited;

    public function auditLabel(): string
    {
        return 'Supplier payment of '.Money::format($this->amount);
    }

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'paid_on' => 'date',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

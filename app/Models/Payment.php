<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\Audited;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['job_card_id', 'contract_id', 'amount', 'method', 'reference', 'gateway_reference', 'paid_at', 'received_by'])]
class Payment extends Model
{
    use Audited;

    public function auditLabel(): string
    {
        return 'Payment of '.Money::format($this->amount);
    }

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'paid_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

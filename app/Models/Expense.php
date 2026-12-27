<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Money the garage spends that is not stock: rent, wages, tools. Parts
 * bought for stock are recorded as deliveries instead.
 */
#[Fillable(['spent_on', 'category', 'description', 'paid_to', 'amount', 'tax', 'method', 'receipt_path'])]
class Expense extends Model
{
    use Audited;

    public function auditLabel(): string
    {
        return 'Expense: '.$this->description;
    }

    protected function casts(): array
    {
        return [
            'spent_on' => 'date',
            'category' => ExpenseCategory::class,
            'method' => PaymentMethod::class,
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (Expense $expense) {
            if ($expense->receipt_path) {
                Storage::disk('local')->delete($expense->receipt_path);
            }
        });
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * The cost to the business: the amount paid less any tax it can reclaim.
     */
    public function net(): int
    {
        return $this->amount - $this->tax;
    }
}

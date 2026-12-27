<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * What the garage has asked a supplier for. It changes no stock: that
 * happens when the delivery is recorded against it.
 */
#[Fillable(['supplier_id', 'expected_on', 'notes'])]
class PurchaseOrder extends Model
{
    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    public const LABELS = [
        self::DRAFT => 'Draft',
        self::SENT => 'Sent to supplier',
        self::RECEIVED => 'Received',
        self::CANCELLED => 'Cancelled',
    ];

    protected $attributes = [
        'status' => self::DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'expected_on' => 'date',
            'sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (PurchaseOrder $order) {
            $order->number = sprintf('%s-%05d', config('garage.purchase_order_prefix'), $order->id);
            $order->saveQuietly();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Purchase::class);
    }

    /**
     * Orders the garage is still waiting for.
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [self::DRAFT, self::SENT]);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::DRAFT, self::SENT], true);
    }

    public function isLate(): bool
    {
        return $this->status === self::SENT && $this->expected_on?->isBefore(today());
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  list<array{part_id: int, quantity: float, unit_cost: int}>  $lines
     */
    public static function raise(array $details, array $lines, ?User $by = null): self
    {
        return DB::transaction(function () use ($details, $lines, $by) {
            $order = new self($details);
            $order->createdBy()->associate($by);
            $order->total = (int) collect($lines)->sum(fn (array $line) => round($line['quantity'] * $line['unit_cost']));
            $order->save();

            $order->items()->createMany($lines);

            return $order;
        });
    }

    public function markSent(): void
    {
        if ($this->status === self::DRAFT) {
            $this->status = self::SENT;
            $this->sent_at = now();
            $this->save();
        }
    }

    public function markReceived(): void
    {
        $this->status = self::RECEIVED;
        $this->save();
    }

    public function cancel(): void
    {
        $this->status = self::CANCELLED;
        $this->save();
    }
}

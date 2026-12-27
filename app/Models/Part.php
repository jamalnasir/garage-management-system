<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Models\Concerns\Audited;
use Database\Factories\PartFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['supplier_id', 'sku', 'oem_number', 'alternative_numbers', 'barcode', 'name', 'location', 'cost_price', 'sell_price', 'warranty_months', 'reorder_level', 'is_active'])]
class Part extends Model
{
    use Audited;

    /** @var list<string> */
    protected array $auditExcept = ['on_hand'];

    public function auditLabel(): string
    {
        return "Part: {$this->name}";
    }

    /** @use HasFactory<PartFactory> */
    use HasFactory;

    protected $attributes = [
        'on_hand' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'on_hand' => 'float',
            'reorder_level' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Parts at or below their reorder level. Parts without a reorder level
     * are bought to order and never raise an alert.
     */
    public function scopeLowStock(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereNotNull('reorder_level')
            ->whereColumn('on_hand', '<=', 'reorder_level');
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereLike('name', "%{$term}%")
            ->orWhereLike('sku', "%{$term}%")
            ->orWhereLike('oem_number', "%{$term}%")
            ->orWhereLike('alternative_numbers', "%{$term}%")
            ->orWhere('barcode', $term));
    }

    /**
     * What the barcode on this part's label says: the maker's barcode if
     * one was scanned in, else the part number, else a code of our own.
     */
    public function labelCode(): string
    {
        return $this->barcode ?? $this->sku ?? sprintf('P%06d', $this->id);
    }

    /**
     * The one part a scanned or typed code stands for, if it is exact.
     */
    public static function findByCode(string $code): ?self
    {
        if ($code === '') {
            return null;
        }

        $matches = static::query()
            ->where('barcode', $code)
            ->orWhere('sku', $code)
            ->when(preg_match('/^P(\d{6,})$/', $code, $own), fn (Builder $query) => $query->orWhere('id', (int) $own[1]))
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function isLow(): bool
    {
        return $this->is_active
            && $this->reorder_level !== null
            && $this->on_hand <= $this->reorder_level;
    }

    /**
     * Every change to the quantity on hand goes through here, so the
     * movement history always adds up to the current figure.
     *
     * @param  array{user_id?: int|null, purchase_id?: int|null, job_card_id?: int|null, note?: string|null}  $context
     */
    public function move(float $quantity, MovementType $type, array $context = []): StockMovement
    {
        return DB::transaction(function () use ($quantity, $type, $context) {
            $onHand = (float) static::whereKey($this->id)->lockForUpdate()->value('on_hand') + $quantity;

            $this->on_hand = $onHand;
            $this->save();

            return $this->movements()->create([
                ...$context,
                'type' => $type,
                'quantity' => $quantity,
                'balance' => $onHand,
            ]);
        });
    }
}

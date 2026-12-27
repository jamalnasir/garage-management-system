<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Takes money off an invoice after it has been issued, without rewriting
 * the invoice itself.
 */
#[Fillable(['reason'])]
class CreditNote extends Model
{
    use Audited;

    /** @var list<string> */
    protected array $auditExcept = ['number'];

    public function auditLabel(): string
    {
        return "Credit note {$this->number}";
    }

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (CreditNote $creditNote) {
            $creditNote->number = sprintf('%s-%05d', config('garage.credit_note_prefix'), $creditNote->id);
            $creditNote->saveQuietly();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * The credited amount without its share of tax.
     */
    public function net(): int
    {
        return $this->amount - $this->tax;
    }
}

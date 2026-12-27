<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a customer was unhappy about, and what the garage did about it.
 */
#[Fillable(['job_card_id', 'received_on', 'details'])]
class Complaint extends Model
{
    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'from_customer' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }

    public function resolve(string $resolution, ?User $by = null): void
    {
        $this->resolution = $resolution;
        $this->resolved_at = now();
        $this->resolvedBy()->associate($by);
        $this->save();
    }

    public function reopen(): void
    {
        $this->resolved_at = null;
        $this->resolvedBy()->dissociate();
        $this->save();
    }
}

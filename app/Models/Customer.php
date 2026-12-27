<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'contact_name', 'phone', 'email', 'accepts_messages', 'address', 'tax_number', 'payment_terms_days', 'is_fleet', 'credit_limit', 'discount_percent', 'requires_order_number', 'notes'])]
class Customer extends Model
{
    use Audited;

    public function auditLabel(): string
    {
        return "Customer: {$this->name}";
    }

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $attributes = [
        'accepts_messages' => true,
        'is_insurer' => false,
        'is_fleet' => false,
        'discount_percent' => 0,
        'requires_order_number' => false,
    ];

    protected function casts(): array
    {
        return [
            'accepts_messages' => 'boolean',
            'is_insurer' => 'boolean',
            'is_fleet' => 'boolean',
            'discount_percent' => 'float',
            'requires_order_number' => 'boolean',
        ];
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * An account customer is invoiced now and pays later, on agreed terms.
     */
    public function isAccount(): bool
    {
        return $this->payment_terms_days !== null;
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class)->latest('received_on')->latest('id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scopeFleets(Builder $query): void
    {
        $query->where('is_fleet', true);
    }

    /**
     * How far past its credit limit the account is with the given amount
     * owed, or null when it has no limit or is within it.
     */
    public function overLimitBy(int $owed): ?int
    {
        return $this->credit_limit !== null && $owed > $this->credit_limit
            ? $owed - $this->credit_limit
            : null;
    }

    /**
     * The account's agreed discount on a subtotal.
     */
    public function discountOn(int $subtotal): int
    {
        return (int) round($subtotal * $this->discount_percent / 100);
    }

    public function scopeInsurers(Builder $query): void
    {
        $query->where('is_insurer', true);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $query->where(function (Builder $query) use ($term) {
            $query->whereLike('name', "%{$term}%")
                ->orWhereLike('phone', "%{$term}%")
                ->orWhereLike('contact_name', "%{$term}%")
                ->orWhereHas('vehicles', fn (Builder $vehicles) => $vehicles
                    ->whereLike('registration', '%'.Vehicle::normalizeRegistration($term).'%'));
        });
    }
}

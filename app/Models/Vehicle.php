<?php

namespace App\Models;

use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Enums\VehicleType;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['registration', 'fleet_number', 'driver_name', 'driver_phone', 'make', 'model', 'version', 'vehicle_type', 'fuel_type', 'transmission', 'year', 'color', 'vin', 'next_service_on', 'notes'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'vehicle_type' => VehicleType::class,
            'fuel_type' => FuelType::class,
            'transmission' => Transmission::class,
            'next_service_on' => 'date',
            'service_reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A new due date starts a new reminder cycle.
        static::updating(function (Vehicle $vehicle) {
            if ($vehicle->isDirty('next_service_on')) {
                $vehicle->service_reminded_at = null;
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class)->latest('starts_on');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Vehicles whose next service falls within the lead time, soonest
     * first, leaving out any that are already booked in or in the workshop.
     */
    public function scopeServiceDue(Builder $query, ?int $withinDays = null): void
    {
        $query->whereNotNull('next_service_on')
            ->where('next_service_on', '<=', today()->addDays($withinDays ?? config('garage.service_reminder_days')))
            ->whereDoesntHave('appointments', fn (Builder $appointments) => $appointments->upcoming())
            ->whereDoesntHave('jobCards', fn (Builder $jobCards) => $jobCards->open())
            ->orderBy('next_service_on');
    }

    public function markReminded(): void
    {
        $this->service_reminded_at = now();
        $this->save();
    }

    /**
     * Look a vehicle up the way the front desk asks for it: by plate,
     * or by the owner's name or phone number.
     *
     * @return Collection<int, self>
     */
    public static function findForFrontDesk(string $term): Collection
    {
        $plate = self::normalizeRegistration($term);

        return self::query()
            ->with('customer')
            ->where(function (Builder $query) use ($term, $plate) {
                $query->whereHas('customer', fn (Builder $customers) => $customers
                    ->whereLike('name', "%{$term}%")
                    ->orWhereLike('phone', "%{$term}%"));

                $query->orWhereLike('fleet_number', "%{$term}%");

                if ($plate !== '') {
                    $query->orWhereLike('registration', "%{$plate}%");
                }
            })
            ->orderBy('registration')
            ->limit(20)
            ->get();
    }

    /**
     * Called when a job is delivered. Leaves a date the front desk set by
     * hand alone if it is still ahead.
     */
    public function scheduleNextService(): void
    {
        if ($this->next_service_on?->isFuture()) {
            return;
        }

        $this->next_service_on = today()->addMonths(config('garage.service_interval_months'));
        $this->save();
    }

    /**
     * The technical details that are known, as one line: "1.6 TDI, diesel, manual".
     */
    public function specification(): string
    {
        return collect([
            $this->version,
            $this->fuel_type?->label(),
            $this->transmission?->label(),
        ])->filter()->map(fn (string $part, int $i) => $i === 0 ? $part : mb_strtolower($part))->implode(', ');
    }

    /**
     * Plates are typed in every imaginable way at the front desk
     * ("abc 123", "ABC-123"), so they are stored without separators.
     */
    public static function normalizeRegistration(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    protected function registration(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => self::normalizeRegistration($value),
        );
    }

    protected function vin(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => filled($value) ? strtoupper(trim($value)) : null,
        );
    }

    protected function title(): Attribute
    {
        return Attribute::make(
            get: fn () => trim("{$this->year} {$this->make} {$this->model}"),
        );
    }
}

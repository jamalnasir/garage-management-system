<?php

namespace App\Models;

use App\Support\VehicleCatalogue;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A booking made by a customer on the public page. Nothing is added to
 * the customer list or the diary until the front desk accepts it.
 */
#[Fillable(['name', 'phone', 'email', 'registration', 'make', 'model', 'preferred_at', 'reason'])]
class BookingRequest extends Model
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    protected $attributes = [
        'status' => self::PENDING,
    ];

    protected function casts(): array
    {
        return [
            'preferred_at' => 'datetime',
        ];
    }

    /**
     * Set when the request came from a signed-in customer on the portal.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    /**
     * Turn the request into an appointment. A vehicle already on record is
     * reused with its owner; otherwise the customer is matched by phone or
     * created, and the vehicle is added to them.
     */
    public function accept(\DateTimeInterface $scheduledAt, ?User $by = null): Appointment
    {
        return DB::transaction(function () use ($scheduledAt, $by) {
            $vehicle = Vehicle::firstWhere('registration', Vehicle::normalizeRegistration($this->registration));

            if (! $vehicle) {
                $customer = Customer::firstWhere('phone', $this->phone)
                    ?? Customer::create(['name' => $this->name, 'phone' => $this->phone, 'email' => $this->email]);

                $vehicle = $customer->vehicles()->create([
                    'registration' => $this->registration,
                    'make' => $this->make,
                    'model' => $this->model,
                ]);

                VehicleCatalogue::learn($this->make, $this->model);
            }

            $appointment = new Appointment(['scheduled_at' => $scheduledAt, 'reason' => $this->reason]);
            $appointment->vehicle()->associate($vehicle);
            $appointment->customer()->associate($vehicle->customer_id);
            $appointment->bookedBy()->associate($by);
            $appointment->save();

            $this->status = self::ACCEPTED;
            $this->appointment()->associate($appointment);
            $this->save();

            return $appointment;
        });
    }

    public function decline(): void
    {
        $this->status = self::DECLINED;
        $this->save();
    }
}

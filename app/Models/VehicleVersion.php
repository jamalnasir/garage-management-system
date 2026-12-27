<?php

namespace App\Models;

use App\Enums\FuelType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'year_from', 'year_to', 'fuel_type'])]
class VehicleVersion extends Model
{
    protected function casts(): array
    {
        return [
            'fuel_type' => FuelType::class,
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'vehicle_model_id');
    }

    public function years(): ?string
    {
        return match (true) {
            $this->year_from && $this->year_to => "{$this->year_from} to {$this->year_to}",
            (bool) $this->year_from => "from {$this->year_from}",
            (bool) $this->year_to => "until {$this->year_to}",
            default => null,
        };
    }
}

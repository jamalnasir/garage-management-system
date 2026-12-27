<?php

namespace App\Models;

use App\Enums\VehicleType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'vehicle_type'])]
class VehicleModel extends Model
{
    protected function casts(): array
    {
        return [
            'vehicle_type' => VehicleType::class,
        ];
    }

    public function make(): BelongsTo
    {
        return $this->belongsTo(VehicleMake::class, 'vehicle_make_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(VehicleVersion::class)->orderBy('name');
    }
}

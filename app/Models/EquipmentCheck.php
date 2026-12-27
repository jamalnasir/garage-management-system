<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One service, repair or calibration of a piece of equipment.
 */
#[Fillable(['done_on', 'details', 'done_by', 'cost'])]
class EquipmentCheck extends Model
{
    protected $attributes = [
        'cost' => 0,
    ];

    protected function casts(): array
    {
        return [
            'done_on' => 'date',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

<?php

namespace App\Models;

use App\Enums\Rating;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['label', 'position', 'rating', 'note'])]
class InspectionItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'rating' => Rating::class,
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }
}

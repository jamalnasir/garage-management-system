<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class VehicleMake extends Model
{
    public function models(): HasMany
    {
        return $this->hasMany(VehicleModel::class)->orderBy('name');
    }

    /**
     * Find a make whatever case it was typed in, so "toyota" and "TOYOTA"
     * do not become separate entries.
     */
    public static function named(string $name): ?self
    {
        return self::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    public static function findOrAdd(string $name): self
    {
        return self::named($name) ?? self::create(['name' => trim($name)]);
    }
}

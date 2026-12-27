<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Photos are kept on the private disk and only ever served through the
 * application, so a job's pictures are not reachable by guessing a URL.
 */
#[Fillable(['inspection_item_id', 'uploaded_by', 'kind', 'path'])]
class Photo extends Model
{
    public const CHECK_IN = 'check_in';

    public const INSPECTION = 'inspection';

    public const SIGNATURE = 'signature';

    protected static function booted(): void
    {
        static::deleted(fn (Photo $photo) => Storage::disk('local')->delete($photo->path));
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function url(): string
    {
        return route('photos.show', $this);
    }

    /**
     * A link a customer can open without signing in, for a limited time.
     */
    public function customerUrl(): string
    {
        return URL::temporarySignedRoute('photos.customer', now()->addDay(), $this);
    }
}

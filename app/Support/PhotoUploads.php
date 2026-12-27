<?php

namespace App\Support;

use App\Models\JobCard;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

class PhotoUploads
{
    public const MAX_PER_UPLOAD = 6;

    /**
     * Validation rules for a field holding several photos.
     *
     * @return array<string, mixed>
     */
    public static function rules(string $field = 'photos'): array
    {
        return [
            $field => ['nullable', 'array', 'max:'.self::MAX_PER_UPLOAD],
            "{$field}.*" => [File::types(['jpg', 'jpeg', 'png', 'webp'])->max('8mb')],
        ];
    }

    /**
     * @param  array<int, UploadedFile>|null  $files
     */
    public static function store(?array $files, JobCard $jobCard, string $kind, ?User $by, ?int $inspectionItemId = null): void
    {
        foreach ($files ?? [] as $file) {
            $jobCard->photos()->create([
                'kind' => $kind,
                'inspection_item_id' => $inspectionItemId,
                'uploaded_by' => $by?->id,
                'path' => $file->store("job-cards/{$jobCard->id}", 'local'),
            ]);
        }
    }
}

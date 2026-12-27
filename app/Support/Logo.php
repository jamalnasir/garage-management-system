<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The garage's logo. It is uploaded on the Settings page and shown on
 * customer-facing pages, emails' linked pages and PDFs.
 */
class Logo
{
    public static function exists(): bool
    {
        $path = config('garage.logo_path');

        return filled($path) && Storage::disk('local')->exists($path);
    }

    public static function url(): ?string
    {
        return self::exists() ? route('logo', ['v' => substr(md5(config('garage.logo_path')), 0, 8)]) : null;
    }

    /**
     * The image inlined as a data URI, for PDFs, which cannot fetch URLs.
     */
    public static function dataUri(): ?string
    {
        if (! self::exists()) {
            return null;
        }

        $path = config('garage.logo_path');
        $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64,".base64_encode(Storage::disk('local')->get($path));
    }

    public static function replace(UploadedFile $file): void
    {
        self::remove();

        GarageSettings::save(['logo_path' => $file->store('branding', 'local')]);
    }

    public static function remove(): void
    {
        if (filled(config('garage.logo_path'))) {
            Storage::disk('local')->delete(config('garage.logo_path'));
        }

        GarageSettings::save(['logo_path' => null]);
    }
}

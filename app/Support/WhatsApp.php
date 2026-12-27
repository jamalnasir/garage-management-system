<?php

namespace App\Support;

/**
 * Builds "click to chat" links. Nothing is sent by the application: the
 * link opens WhatsApp on the staff member's device with the message typed.
 */
class WhatsApp
{
    public static function link(string $phone, string $message): ?string
    {
        $number = self::international($phone);

        return $number ? 'https://wa.me/'.$number.'?text='.rawurlencode($message) : null;
    }

    /**
     * Digits only, with country code. Returns null when a local number
     * cannot be completed because no country code is configured.
     */
    public static function international(string $phone): ?string
    {
        $hasPlus = str_starts_with(trim($phone), '+');
        $digits = preg_replace('/\D/', '', $phone);

        if ($digits === '') {
            return null;
        }

        if ($hasPlus) {
            return $digits;
        }

        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        $countryCode = preg_replace('/\D/', '', (string) config('garage.phone_country_code'));

        if ($countryCode === '') {
            return null;
        }

        return $countryCode.ltrim($digits, '0');
    }
}

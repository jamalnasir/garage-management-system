<?php

namespace App\Support;

/**
 * Time-based one-time codes as authenticator apps make them (RFC 6238):
 * six digits from a shared secret, changing every thirty seconds.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    /**
     * A new secret, in the base32 form authenticator apps expect.
     */
    public static function secret(): string
    {
        $secret = '';

        foreach (unpack('C*', random_bytes(20)) as $byte) {
            $secret .= self::ALPHABET[$byte & 31];
        }

        return $secret;
    }

    public static function code(string $secret, ?int $at = null): string
    {
        $counter = intdiv($at ?? now()->getTimestamp(), self::PERIOD);
        $hash = hash_hmac('sha1', pack('J', $counter), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * A code is accepted for the period it was made in and the one either
     * side, to allow for clocks that are a little apart.
     */
    public static function verify(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $now = now()->getTimestamp();

        foreach ([-1, 0, 1] as $step) {
            if (hash_equals(self::code($secret, $now + $step * self::PERIOD), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The address an authenticator app reads to add the account.
     */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode("{$issuer}:{$account}")
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&digits=6&period='.self::PERIOD;
    }

    /**
     * The secret in groups of four, easier to type into an app.
     */
    public static function spaced(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    private static function decode(string $secret): string
    {
        $bits = '';

        foreach (str_split(strtoupper($secret)) as $character) {
            $position = strpos(self::ALPHABET, $character);

            if ($position !== false) {
                $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
            }
        }

        $bytes = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(bindec($byte));
            }
        }

        return $bytes;
    }
}

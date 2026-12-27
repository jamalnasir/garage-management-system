<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A one-time sign-in link for a customer. Only a hash of the link's
 * secret is kept, so the table alone cannot be used to sign in.
 */
class PortalToken extends Model
{
    public const MINUTES_VALID = 30;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Make a link for the customer and return its address.
     */
    public static function issue(Customer $customer): string
    {
        $secret = Str::random(48);

        $token = new self;
        $token->customer()->associate($customer);
        $token->token_hash = hash('sha256', $secret);
        $token->expires_at = now()->addMinutes(self::MINUTES_VALID);
        $token->save();

        self::query()->where('expires_at', '<', now()->subDay())->delete();

        return route('portal.enter', $secret);
    }

    /**
     * The customer a link belongs to, if it is still good. A link works once.
     */
    public static function redeem(string $secret): ?Customer
    {
        $token = self::query()
            ->where('token_hash', hash('sha256', $secret))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $token) {
            return null;
        }

        $token->used_at = now();
        $token->save();

        return $token->customer;
    }
}

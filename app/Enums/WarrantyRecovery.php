<?php

namespace App\Enums;

/**
 * Where a claim against the supplier of a faulty part stands.
 */
enum WarrantyRecovery: string
{
    case ToClaim = 'to_claim';
    case Claimed = 'claimed';
    case Recovered = 'recovered';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::ToClaim => 'To claim from the supplier',
            self::Claimed => 'Claimed, waiting for an answer',
            self::Recovered => 'Paid or credited by the supplier',
            self::Refused => 'Refused by the supplier',
        };
    }

    /**
     * Still needs someone to chase it.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::ToClaim, self::Claimed], true);
    }
}

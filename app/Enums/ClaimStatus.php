<?php

namespace App\Enums;

/**
 * How far an insurance claim has got with the insurer.
 */
enum ClaimStatus: string
{
    case Reported = 'reported';
    case Assessment = 'assessment';
    case Authorised = 'authorised';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Reported => 'Reported to the insurer',
            self::Assessment => 'Waiting for the assessor',
            self::Authorised => 'Authorised by the insurer',
            self::Declined => 'Declined by the insurer',
        };
    }
}

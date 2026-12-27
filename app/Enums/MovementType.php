<?php

namespace App\Enums;

enum MovementType: string
{
    case Purchase = 'purchase';
    case Issue = 'issue';
    case Return = 'return';
    case Adjustment = 'adjustment';
    case SupplierReturn = 'supplier_return';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Received from supplier',
            self::Issue => 'Used on a job',
            self::Return => 'Returned from a job',
            self::Adjustment => 'Stock count correction',
            self::SupplierReturn => 'Sent back to supplier',
        };
    }
}

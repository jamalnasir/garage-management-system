<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Rent = 'rent';
    case Utilities = 'utilities';
    case Wages = 'wages';
    case Tools = 'tools';
    case Supplies = 'supplies';
    case Subcontract = 'subcontract';
    case Marketing = 'marketing';
    case Insurance = 'insurance';
    case Fees = 'fees';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rent => 'Rent',
            self::Utilities => 'Electricity, water, phone',
            self::Wages => 'Wages',
            self::Tools => 'Tools and equipment',
            self::Supplies => 'Workshop supplies',
            self::Subcontract => 'Work sent out',
            self::Marketing => 'Advertising',
            self::Insurance => 'Insurance',
            self::Fees => 'Bank and licence fees',
            self::Other => 'Other',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RoomNumber: string implements HasLabel, HasColor
{
    case A_1 = '1';
    case A_2 = '2';
    case A_3 = '3';
    case A_4 = '4';
    case A_5 = '5';
    case A_6 = '6';
    case A_7 = '7';
    case A_8 = '8';
    case A_9 = '9';
    case A_10 = '10';
    case A_11 = '11';
    case A_12 = '12';
    case A_13 = '13';
    case CUSTOM = 'Custom';

    public function getLabel(): string
    {
        return match ($this) {
            self::A_1 => 'A-1',
            self::A_2 => 'A-2',
            self::A_3 => 'A-3',
            self::A_4 => 'A-4',
            self::A_5 => 'A-5',
            self::A_6 => 'A-6',
            self::A_7 => 'A-7',
            self::A_8 => 'A-8',
            self::A_9 => 'A-9',
            self::A_10 => 'A-10',
            self::A_11 => 'A-11',
            self::A_12 => 'A-12',
            self::A_13 => 'A-13',
            self::CUSTOM => 'Custom (Enter manually)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::A_1, self::A_2, self::A_3, self::A_4, self::A_5,
            self::A_6, self::A_7, self::A_8, self::A_9, self::A_10,
            self::A_11, self::A_12, self::A_13 => 'amber',
            self::CUSTOM => 'gray',
        };
    }

    public static function forFilamentSelect(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])
            ->toArray();
    }

    public static function getPredefinedRooms(): array
    {
        return collect(self::cases())
            ->filter(fn ($c) => $c !== self::CUSTOM)
            ->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])
            ->toArray();
    }
}
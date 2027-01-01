<?php

namespace App\Enums;

enum SchoolLevel: string
{
    case TK = 'tk';
    case SD = 'sd';
    case SMP = 'smp';
    case SMA = 'sma';
    case SMK = 'smk';
    case SLB = 'slb';
    case PT = 'pt';

    public function label(): string
    {
        return match ($this) {
            self::TK => 'TK / PAUD',
            self::SD => 'SD / MI',
            self::SMP => 'SMP / MTs',
            self::SMA => 'SMA / MA',
            self::SMK => 'SMK / MAK',
            self::SLB => 'SLB',
            self::PT => 'Perguruan Tinggi',
        };
    }

    public function isCollege(): bool
    {
        return $this === self::PT;
    }

    /**
     * Tingkat kelas yang sah untuk jenjang ini. Perguruan tinggi memakai tahun kuliah.
     *
     * @return array{0: int, 1: int}
     */
    public function gradeRange(): array
    {
        return match ($this) {
            self::TK => [1, 2],
            self::SD => [1, 6],
            self::SMP => [7, 9],
            self::SMA => [10, 12],
            self::SMK => [10, 13],
            self::SLB => [1, 12],
            self::PT => [1, 7],
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}

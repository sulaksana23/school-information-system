<?php

namespace App\Enums;

/** Keputusan akhir tahun pada rapor semester 2. */
enum ReportDecision: string
{
    case PROMOTED = 'promoted';
    case RETAINED = 'retained';
    case GRADUATED = 'graduated';

    public function label(): string
    {
        return match ($this) {
            self::PROMOTED => 'Naik kelas',
            self::RETAINED => 'Tinggal kelas',
            self::GRADUATED => 'Lulus',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}

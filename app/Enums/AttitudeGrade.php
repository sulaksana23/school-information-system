<?php

namespace App\Enums;

enum AttitudeGrade: string
{
    case EXCELLENT = 'excellent';
    case GOOD = 'good';
    case FAIR = 'fair';
    case NEEDS_GUIDANCE = 'needs_guidance';

    public function label(): string
    {
        return match ($this) {
            self::EXCELLENT => 'Sangat baik',
            self::GOOD => 'Baik',
            self::FAIR => 'Cukup',
            self::NEEDS_GUIDANCE => 'Perlu bimbingan',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}

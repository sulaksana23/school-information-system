<?php

namespace App\Support;

use App\Models\AcademicYear;
use Carbon\CarbonImmutable;

/** Pembagian tahun ajaran menjadi semester 1 (ganjil) dan 2 (genap). */
final class Semester
{
    /** Awal semester 2: tanggal yang diatur sekolah, atau enam bulan setelah tahun ajaran mulai. */
    public static function secondStartsAt(AcademicYear $year): string
    {
        return ($year->second_semester_starts_at
            ?? CarbonImmutable::parse($year->starts_at)->addMonthsNoOverflow(6))->format('Y-m-d');
    }

    public static function forDate(AcademicYear $year, string $date): int
    {
        return $date >= self::secondStartsAt($year) ? 2 : 1;
    }

    public static function label(int $semester): string
    {
        return $semester === 2 ? '2 (Genap)' : '1 (Ganjil)';
    }

    /** @return list<array{value: int, label: string}> */
    public static function options(): array
    {
        return [['value' => 1, 'label' => 'Semester 1 (Ganjil)'], ['value' => 2, 'label' => 'Semester 2 (Genap)']];
    }
}

<?php

namespace App\Support;

/** Nilai akhir satu mata pelajaran dari asesmen yang sudah dinormalisasi ke 0-100. */
final class FinalScore
{
    /**
     * Tanpa bobot: rata-rata semua asesmen. Dengan bobot: rata-rata tiap jenis
     * dikali bobotnya; jenis yang belum dinilai tidak ikut, jadi bobot sisanya
     * disetarakan kembali menjadi 100%.
     *
     * @param  array<string, array{total: float, count: int}>  $groups  per jenis asesmen
     * @param  array<string, int>|null  $weights
     */
    public static function calculate(array $groups, ?array $weights): ?float
    {
        $groups = array_filter($groups, fn (array $group) => $group['count'] > 0);
        if ($weights === null) {
            $count = array_sum(array_column($groups, 'count'));

            return $count === 0 ? null : round(array_sum(array_column($groups, 'total')) / $count, 2);
        }

        $sum = 0.0;
        $weight = 0;
        foreach ($groups as $category => $group) {
            $share = $weights[$category] ?? 0;
            $sum += $share * $group['total'] / $group['count'];
            $weight += $share;
        }

        return $weight === 0 ? null : round($sum / $weight, 2);
    }

    /**
     * @param  iterable<array{category: string, percentage: float|null}>  $assessments
     * @return array<string, array{total: float, count: int}>
     */
    public static function group(iterable $assessments): array
    {
        $groups = [];
        foreach ($assessments as $row) {
            if ($row['percentage'] !== null) {
                $groups[$row['category']] ??= ['total' => 0.0, 'count' => 0];
                $groups[$row['category']]['total'] += $row['percentage'];
                $groups[$row['category']]['count']++;
            }
        }

        return $groups;
    }
}

<?php

namespace App\Support;

/** Mengubah nilai akhir (0-100) menjadi predikat rapor atau huruf mutu kampus. */
final class GradeScale
{
    public static function passingScore(?float $subjectScore): float
    {
        return $subjectScore ?? (float) config('school.default_passing_score', 75);
    }

    /** Predikat A-D: rentang KKM sampai 100 dibagi tiga, di bawah KKM menjadi D. */
    public static function predicate(float $score, float $passingScore): string
    {
        $step = (100 - $passingScore) / 3;

        return match (true) {
            $score < $passingScore => 'D',
            $score >= $passingScore + 2 * $step => 'A',
            $score >= $passingScore + $step => 'B',
            default => 'C',
        };
    }

    public static function description(string $predicate, ?string $subject): string
    {
        $level = match ($predicate) {
            'A' => 'Menunjukkan penguasaan yang sangat baik',
            'B' => 'Menunjukkan penguasaan yang baik',
            'C' => 'Menunjukkan penguasaan yang cukup',
            default => 'Masih memerlukan pendampingan',
        };

        return trim("{$level} pada materi {$subject}").'.';
    }

    /** @return array{letter: string, points: float} */
    public static function letter(float $score): array
    {
        foreach ((array) config('school.letter_grades') as [$minimum, $letter, $points]) {
            if ($score >= $minimum) {
                return ['letter' => $letter, 'points' => (float) $points];
            }
        }

        return ['letter' => 'E', 'points' => 0.0];
    }
}

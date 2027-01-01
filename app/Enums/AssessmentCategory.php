<?php

namespace App\Enums;

/** Jenis asesmen; bobotnya diatur per mata pelajaran (kolom subjects.weight_*). */
enum AssessmentCategory: string
{
    case TASK = 'task';
    case PRACTICE = 'practice';
    case MIDTERM = 'midterm';
    case FINAL = 'final';

    public function label(): string
    {
        return match ($this) {
            self::TASK => 'Tugas / harian',
            self::PRACTICE => 'Praktik / proyek',
            self::MIDTERM => 'Tengah semester (UTS)',
            self::FINAL => 'Akhir semester (UAS)',
        };
    }

    /** Tebakan awal dari nama asesmen; guru tetap dapat mengubahnya. */
    public static function guess(string $name): self
    {
        $name = mb_strtolower($name);

        return match (true) {
            preg_match('/\b(uts|pts)\b|tengah semester/', $name) === 1 => self::MIDTERM,
            preg_match('/\b(uas|pas|pat)\b|akhir (semester|tahun)|ujian akhir/', $name) === 1 => self::FINAL,
            preg_match('/praktik|praktek|proyek/', $name) === 1 => self::PRACTICE,
            default => self::TASK,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}

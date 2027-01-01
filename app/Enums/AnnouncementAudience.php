<?php

namespace App\Enums;

enum AnnouncementAudience: string
{
    case ALL = 'all';
    case STAFF = 'staff';
    case PORTAL = 'portal';

    public function label(): string
    {
        return match ($this) {
            self::ALL => 'Semua anggota sekolah',
            self::STAFF => 'Guru dan staf',
            self::PORTAL => 'Siswa dan wali',
        };
    }

    /** @return list<self> penerima yang berlaku untuk satu peran */
    public static function visibleTo(?SchoolRole $role): array
    {
        return match ($role) {
            null => [],
            SchoolRole::GUARDIAN => [self::ALL, self::PORTAL],
            default => [self::ALL, self::STAFF],
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $item) => ['value' => $item->value, 'label' => $item->label()], self::cases());
    }
}

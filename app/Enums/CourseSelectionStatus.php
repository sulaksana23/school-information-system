<?php

namespace App\Enums;

enum CourseSelectionStatus: string
{
    case DRAFT = 'draft';
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case RETURNED = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draf',
            self::SUBMITTED => 'Menunggu persetujuan',
            self::APPROVED => 'Disetujui',
            self::RETURNED => 'Perlu diperbaiki',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::DRAFT, self::RETURNED], true);
    }
}

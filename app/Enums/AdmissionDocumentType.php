<?php

namespace App\Enums;

enum AdmissionDocumentType: string
{
    case BIRTH_CERTIFICATE = 'birth_certificate';
    case FAMILY_CARD = 'family_card';
    case PHOTO = 'photo';
    case REPORT_CARD = 'report_card';

    public function label(): string
    {
        return match ($this) {
            self::BIRTH_CERTIFICATE => 'Akta kelahiran',
            self::FAMILY_CARD => 'Kartu keluarga',
            self::PHOTO => 'Pas foto',
            self::REPORT_CARD => 'Rapor atau ijazah terakhir',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $item) => ['value' => $item->value, 'label' => $item->label()], self::cases());
    }
}

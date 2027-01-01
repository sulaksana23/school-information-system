<?php

namespace App\Enums;

/** Dihitung dari jumlah terbayar dan jatuh tempo; tidak disimpan. */
enum InvoiceStatus: string
{
    case UNPAID = 'unpaid';
    case PARTIAL = 'partial';
    case OVERDUE = 'overdue';
    case PAID = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::UNPAID => 'Belum dibayar',
            self::PARTIAL => 'Dibayar sebagian',
            self::OVERDUE => 'Lewat jatuh tempo',
            self::PAID => 'Lunas',
        };
    }

    public static function resolve(int $amount, int $paid, string $dueOn, string $today): self
    {
        return match (true) {
            $paid >= $amount => self::PAID,
            $dueOn < $today => self::OVERDUE,
            $paid > 0 => self::PARTIAL,
            default => self::UNPAID,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}

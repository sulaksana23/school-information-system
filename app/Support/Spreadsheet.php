<?php

namespace App\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Baca/tulis berkas Excel (.xlsx). */
final class Spreadsheet
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * Teks ditulis sebagai sel teks: NIS "0012" tetap utuh dan "=1+1" tidak dihitung.
     *
     * @param  iterable<array<int, string|int|float|null>>  $rows  baris pertama adalah judul kolom
     */
    public static function download(iterable $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $path = tempnam(sys_get_temp_dir(), 'xlsx');
            try {
                $writer = new Writer;
                $writer->openToFile($path);
                foreach ($rows as $row) {
                    $writer->addRow(new Row(array_map(
                        fn ($value) => is_string($value) ? new StringCell($value) : Cell::fromValue($value), array_values($row))));
                }
                $writer->close();
                readfile($path);
            } finally {
                @unlink($path);
            }
        }, $filename, ['Content-Type' => self::MIME]);
    }

    /**
     * Baris lembar pertama, semua nilai sebagai teks; tanggal menjadi Y-m-d.
     *
     * @return \Generator<int, list<string>> nomor baris => isi sel
     */
    public static function read(string $path): \Generator
    {
        $reader = new Reader;
        $reader->open($path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    yield $line => array_map(self::text(...), $row->toArray());
                }
                break;
            }
        } finally {
            $reader->close();
        }
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => sprintf('%.0f', $value),
            is_scalar($value) => trim((string) $value),
            default => '',
        };
    }
}

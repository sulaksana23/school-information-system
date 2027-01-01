<?php

namespace App\Console\Commands;

use App\Models\AdmissionDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cadangan basis data tanpa bergantung pada biner mariadb-dump: skema dan isi
 * tabel ditulis sebagai SQL lalu digzip. Aman dijalankan di dalam container
 * app, dan dapat dijadwalkan lewat `php artisan schedule:work` / schedule:run.
 *
 * Pemulihan: `gunzip -c berkas.sql.gz | php artisan db:seed` tidak dipakai —
 * gunakan klien basis data, mis. `gunzip -c backup.sql.gz | mariadb -u root -p db`.
 */
class BackupDatabaseCommand extends Command
{
    protected $signature = 'school:backup
        {--path= : Folder tujuan (default config school.backup_path)}
        {--keep= : Jumlah berkas yang disimpan (default config school.backup_keep)}
        {--no-prune : Jangan hapus cadangan lama}';

    protected $description = 'Buat cadangan basis data (.sql.gz) dan pangkas cadangan lama';

    public function handle(): int
    {
        $directory = (string) ($this->option('path') ?: config('school.backup_path', storage_path('backups')));
        $keep = max(1, (int) ($this->option('keep') ?: config('school.backup_keep', 14)));

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            $this->error("Folder cadangan tidak dapat dibuat: {$directory}");

            return self::FAILURE;
        }

        $target = $directory.'/school-'.now()->format('Ymd_His').'.sql.gz';
        $partial = $target.'.partial';

        $this->info("Mencadangkan basis data ke {$target}");

        try {
            $this->writeDump($partial);
        } catch (\Throwable $exception) {
            @unlink($partial);
            report($exception);
            $this->error('Cadangan gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        if (! is_file($partial) || filesize($partial) === 0) {
            @unlink($partial);
            $this->error('Cadangan gagal: berkas kosong.');

            return self::FAILURE;
        }

        rename($partial, $target);
        $this->info('Selesai: '.number_format(filesize($target) / 1024, 1).' KB');

        $this->mirrorDocuments($directory);

        if (! $this->option('no-prune')) {
            $this->prune($directory, $keep);
        }

        return self::SUCCESS;
    }

    /**
     * Berkas pendaftar ada di disk, bukan di basis data, jadi disalin ke folder
     * cadangan. Hanya berkas baru yang disalin; yang datanya sudah dihapus ikut dihapus.
     */
    private function mirrorDocuments(string $directory): void
    {
        // deploy.sh mencadangkan sebelum migrasi, jadi tabelnya bisa belum ada.
        if (! Schema::hasTable('admission_documents')) {
            return;
        }
        $disk = Storage::disk(AdmissionDocument::DISK);
        $wanted = DB::table('admission_documents')->pluck('path')->all();
        $copied = 0;
        foreach ($wanted as $path) {
            $target = $directory.'/'.$path;
            if (is_file($target) || ! $disk->exists($path)) {
                continue;
            }
            File::ensureDirectoryExists(dirname($target));
            // Ditulis lewat nama sementara supaya salinan yang terputus tidak dianggap lengkap.
            if (! copy($disk->path($path), $target.'.partial') || ! rename($target.'.partial', $target)) {
                throw new RuntimeException("Berkas pendaftar tidak dapat dicadangkan: {$path}");
            }
            $copied++;
        }

        $folder = $directory.'/'.AdmissionDocument::FOLDER;
        foreach (is_dir($folder) ? File::allFiles($folder) : [] as $file) {
            if (! in_array(AdmissionDocument::FOLDER.'/'.str_replace('\\', '/', $file->getRelativePathname()), $wanted, true)) {
                @unlink($file->getPathname());
            }
        }
        if ($wanted !== []) {
            $this->info(count($wanted)." berkas pendaftar, {$copied} baru disalin");
        }
    }

    private function writeDump(string $path): void
    {
        $handle = gzopen($path, 'wb9');
        if ($handle === false) {
            throw new RuntimeException('Tidak dapat membuka berkas tujuan untuk ditulis.');
        }

        $write = function (string $line) use ($handle): void {
            gzwrite($handle, $line."\n");
        };

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $write('-- Cadangan Sistem Informasi Sekolah');
        $write('-- Dibuat: '.now()->toIso8601String());
        $write('-- Driver: '.$driver.' · Basis data: '.$connection->getDatabaseName());
        $write('SET NAMES utf8mb4;');
        $write('SET FOREIGN_KEY_CHECKS=0;');

        foreach ($this->tables() as $table) {
            $this->dumpTable($table, $driver, $write);
        }

        $write('SET FOREIGN_KEY_CHECKS=1;');
        gzclose($handle);

        // Pastikan arsip gzip utuh sebelum berkas dianggap sah.
        $test = gzopen($path, 'rb');
        if ($test === false || gzread($test, 1) === false) {
            throw new RuntimeException('Berkas gzip tidak dapat dibaca ulang.');
        }
        gzclose($test);
    }

    /** @return list<string> */
    private function tables(): array
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn (string $name) => Str::startsWith($name, ['sqlite_']))
            ->values()
            ->all();
    }

    private function dumpTable(string $table, string $driver, callable $write): void
    {
        $write('');
        $write("-- Tabel {$table}");
        $write('DROP TABLE IF EXISTS '.$this->quote($table, $driver).';');

        $create = match ($driver) {
            'sqlite' => DB::selectOne("select sql from sqlite_master where type = 'table' and name = ?", [$table])?->sql,
            default => DB::selectOne('SHOW CREATE TABLE '.$this->quote($table, $driver))->{'Create Table'} ?? null,
        };
        if (is_string($create) && $create !== '') {
            $write($create.';');
        }

        $columns = Schema::getColumnListing($table);
        if ($columns === []) {
            return;
        }
        $columnList = implode(', ', array_map(fn (string $column) => $this->quote($column, $driver), $columns));

        // Baca per potongan supaya tabel besar tidak memuat seluruh baris sekaligus.
        DB::table($table)->orderBy($columns[0])->chunk(500, function ($rows) use ($table, $columns, $columnList, $driver, $write): void {
            foreach ($rows as $row) {
                $values = array_map(fn (string $column) => $this->value($row->{$column} ?? null, $driver), $columns);
                $write('INSERT INTO '.$this->quote($table, $driver)." ({$columnList}) VALUES (".implode(', ', $values).');');
            }
        });
    }

    private function value(mixed $value, string $driver): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        // Escape khusus MySQL; SQLite memakai kutip tunggal ganda.
        $escaped = $driver === 'sqlite'
            ? str_replace("'", "''", (string) $value)
            : str_replace(['\\', "'", "\0", "\n", "\r", "\x1a"], ['\\\\', "\\'", '\\0', '\\n', '\\r', '\\Z'], (string) $value);

        return "'".$escaped."'";
    }

    private function quote(string $identifier, string $driver): string
    {
        return $driver === 'sqlite' ? '"'.$identifier.'"' : '`'.$identifier.'`';
    }

    private function prune(string $directory, int $keep): void
    {
        $files = glob($directory.'/school-*.sql.gz') ?: [];
        usort($files, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
            $this->line('Hapus cadangan lama: '.basename($old));
        }
    }
}

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Undangan anggota sekolah
    |--------------------------------------------------------------------------
    |
    | Berapa hari tautan undangan tetap berlaku. Undangan yang kedaluwarsa
    | tidak dapat diterima dan harus dikirim ulang oleh admin sekolah.
    |
    */

    'invitation_expiry_days' => (int) env('SCHOOL_INVITATION_EXPIRY_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Cadangan basis data
    |--------------------------------------------------------------------------
    |
    | Dipakai perintah `php artisan school:backup` (dijadwalkan harian lewat
    | routes/console.php). `backup_keep` = jumlah berkas yang disimpan.
    |
    */

    'backup_path' => env('BACKUP_DIR', storage_path('backups')),
    'backup_keep' => (int) env('BACKUP_RETENTION', 14),
    'backup_enabled' => (bool) env('BACKUP_ENABLED', true),
    'backup_time' => env('BACKUP_TIME', '02:00'),

    /*
    |--------------------------------------------------------------------------
    | Penilaian
    |--------------------------------------------------------------------------
    |
    | `default_passing_score` = KKM untuk mata pelajaran yang belum mengatur
    | KKM sendiri. `letter_grades` = skala huruf mutu perguruan tinggi
    | [nilai minimum, huruf, bobot], dari tertinggi; sesuaikan dengan
    | peraturan akademik kampus.
    |
    */

    'default_passing_score' => (float) env('SCHOOL_DEFAULT_PASSING_SCORE', 75),
    'letter_grades' => [
        [85, 'A', 4.0],
        [80, 'AB', 3.5],
        [70, 'B', 3.0],
        [65, 'BC', 2.5],
        [55, 'C', 2.0],
        [40, 'D', 1.0],
        [0, 'E', 0.0],
    ],

    /*
    |--------------------------------------------------------------------------
    | KRS perguruan tinggi
    |--------------------------------------------------------------------------
    |
    | `credit_limits` = batas SKS menurut IP semester sebelumnya [IP minimum,
    | SKS maksimum], dari tertinggi. `first_semester_credits` berlaku bila belum
    | ada IP. Sesuaikan dengan peraturan akademik kampus.
    |
    */

    'first_semester_credits' => (int) env('SCHOOL_FIRST_SEMESTER_CREDITS', 24),
    'credit_limits' => [[3.0, 24], [2.5, 21], [2.0, 18], [0, 15]],

];

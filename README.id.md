[English](README.md) | Bahasa Indonesia

<p align="center">
  <img src="docs/diagrams/banner.svg" alt="Sistem Informasi Sekolah — administrasi dan akademik multi-sekolah" width="100%">
</p>

<p align="center">
  <a href="https://www.php.net/"><img alt="PHP" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white"></a>
  <a href="https://laravel.com/"><img alt="Laravel" src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white"></a>
  <a href="https://inertiajs.com/"><img alt="Inertia.js" src="https://img.shields.io/badge/Inertia.js-v2-9553E9?style=flat-square&logo=inertia&logoColor=white"></a>
  <a href="https://react.dev/"><img alt="React" src="https://img.shields.io/badge/React-19-61DAFB?style=flat-square&logo=react&logoColor=black"></a>
  <a href="https://www.typescriptlang.org/"><img alt="TypeScript" src="https://img.shields.io/badge/TypeScript-5.9-3178C6?style=flat-square&logo=typescript&logoColor=white"></a>
  <a href="https://mariadb.org/"><img alt="MariaDB" src="https://img.shields.io/badge/MariaDB-003545?style=flat-square&logo=mariadb&logoColor=white"></a>
  <a href="https://www.docker.com/"><img alt="Docker" src="https://img.shields.io/badge/Docker-Compose-2496ED?style=flat-square&logo=docker&logoColor=white"></a>
  <a href="LICENSE"><img alt="License" src="https://img.shields.io/badge/License-MIT-005f33?style=flat-square"></a>
</p>

<p align="center">
  Aplikasi administrasi dan akademik <strong>multi-sekolah</strong>, dari SD sampai perguruan tinggi, dalam satu instalasi.<br>
  Master data, penempatan siswa, penugasan guru, absensi, nilai, dan cetak rapor — dengan isolasi data per sekolah.
</p>

![Dashboard sekolah](docs/screenshots/dashboard.png)

| Jadwal pelajaran | Input nilai |
|---|---|
| ![Jadwal mingguan](docs/screenshots/timetable.png) | ![Pengisian nilai satu asesmen](docs/screenshots/grades.png) |
| **Rapor siswa** | **Portal siswa/wali** |
| ![Rapor siap cetak A4](docs/screenshots/report-card.png) | ![Portal siswa dan wali](docs/screenshots/portal.png) |
| **Rapor satu kelas** | **KHS perguruan tinggi** |
| ![Daftar rapor sekelas beserta status terbit](docs/screenshots/report-cards.png) | ![KHS dengan SKS, huruf mutu, dan IPK](docs/screenshots/study-result.png) |
| **Tagihan & pembayaran** | **PPDB** |
| ![Daftar tagihan dengan sisa dan status bayar](docs/screenshots/invoices.png) | ![Gelombang pendaftaran dan daftar pendaftar](docs/screenshots/admissions.png) |
| **Pengumuman** | **Koreksi nilai terkunci** |
| ![Daftar pengumuman dengan penerima dan tanggal tayang](docs/screenshots/announcements.png) | ![Permintaan koreksi dengan nilai lama dan baru](docs/screenshots/grade-corrections.png) |
| **Kenaikan kelas** | **KRS mahasiswa** |
| ![Memindahkan satu kelas ke tahun berikutnya](docs/screenshots/promotions.png) | ![KRS yang menunggu persetujuan dosen wali](docs/screenshots/course-selection.png) |

Tangkapan layar memakai sekolah fiktif dari `school:demo`.

---

## Daftar isi

- [Ringkasan](#ringkasan)
- [Fitur](#fitur)
- [Arsitektur](#arsitektur)
- [Alur & diagram](#alur--diagram)
- [Peran & hak akses](#peran--hak-akses)
- [Stack teknologi](#stack-teknologi)
- [Struktur proyek](#struktur-proyek)
- [Menjalankan proyek](#menjalankan-proyek)
- [Onboarding sekolah](#onboarding-sekolah)
- [Perintah umum](#perintah-umum)
- [Pengujian & kualitas kode](#pengujian--kualitas-kode)
- [Keamanan & isolasi tenant](#keamanan--isolasi-tenant)
- [Dokumentasi](#dokumentasi)
- [Lisensi](#lisensi)

---

## Ringkasan

Sistem Informasi Sekolah memusatkan administrasi sekolah dan pencatatan akademik untuk **banyak
sekolah (tenant)** dalam satu aplikasi. Setiap sekolah memiliki data master, keanggotaan, dan data
akademiknya sendiri. Pengguna bisa menjadi anggota lebih dari satu sekolah dengan peran berbeda di
masing-masing sekolah.

Aplikasi ini adalah MVP yang sudah berjalan dan siap dipakai untuk uji operasional. Keputusan
kebijakan sekolah (pendaftaran, peran kepala sekolah, format NIS/NIP, kalender akademik) masih
bersifat sementara dan perlu disahkan sebelum memakai data nyata — lihat
[PRD](docs/requirements/PRD-Sistem-Informasi-Sekolah.md).

| Aspek | Keterangan |
|---|---|
| Model tenant | Tenant = baris `schools`; keanggotaan per sekolah di `school_memberships` |
| Isolasi data | Kolom `school_id` di semua tabel data sekolah + global scope `BelongsToTenant` |
| Fail-closed | Tanpa konteks sekolah: query mengembalikan nol baris, Gate gagal, request dialihkan |
| Autentikasi | Sesi Laravel (email + password, remember me); API auth belum tersedia |
| Onboarding | Pendaftaran mandiri **tidak** memberi akses sekolah; keanggotaan ditetapkan operator lewat Artisan |
| Antarmuka | Inertia.js v2 + React 19 + TypeScript (SPA tanpa API terpisah) |

---

## Fitur

**Halaman depan & akun**

- Halaman depan publik `/` (tanpa login): profil dan angka agregat satu sekolah, dipilih lewat
  `LANDING_SCHOOL_ID` atau sekolah pertama bila kosong.
- Profil akun `/profile`: lihat keanggotaan di semua sekolah, ubah nama/email, ganti password
  (butuh password lama). Tersedia juga untuk akun yang belum tergabung di sekolah mana pun.

**Tenant & akses**

- Pemilih sekolah aktif; konteks sekolah dibentuk ulang pada setiap request.
- Peran per sekolah: `admin`, `staff`, `teacher`, `guardian` (wali/siswa, hanya portal baca-saja).
- Permission dihitung dari peran sekolah aktif: `school.manage`, `school.academic`, `school.report`, `school.members`.
- Halaman `/no-school` untuk akun yang belum tergabung di sekolah mana pun.
- Undangan anggota via email: admin mengirim undangan ke alamat mana pun; penerima masuk atau mendaftar dengan email yang sama lalu menerima keanggotaan otomatis. Tautan berlaku `SCHOOL_INVITATION_EXPIRY_DAYS` hari (default 7), sekali pakai, dan dapat dibatalkan.
- Verifikasi email opsional (`EMAIL_VERIFICATION_REQUIRED=true`): bila aktif, area sekolah menuntut email terverifikasi; halaman verifikasi menyediakan kirim ulang tautan.

**Master data**

- Profil sekolah: NPSN, jenjang, akreditasi, kontak, kepala sekolah, tahun berdiri.
- Siswa: NIS, NISN, identitas, status — unik per sekolah.
- Guru: nomor pegawai, kontak, status, tautan ke akun login.
- Kelas: tingkat, rombel, wali kelas — unik per sekolah.
- Mata pelajaran: kode (unik per sekolah), nama, kelompok, serta KKM atau SKS.
- Tahun ajaran: periode dan satu tahun ajaran aktif per sekolah.
- Arsip siswa/guru: data yang dihapus dapat dilihat dan dipulihkan; nomor uniknya diambil kembali saat restore dan ditolak dengan pesan jelas bila nomor itu sudah dipakai data aktif.
- Logo sekolah (PNG/JPG/WebP, maks. 512 KB): tampil di kop rapor, kuitansi, dan halaman depan; tersimpan di basis data sehingga ikut dicadangkan.
- Impor/ekspor siswa dalam Excel (.xlsx) atau CSV: unduh template, impor massal (maks. 1.000 baris) dengan validasi per baris dan normalisasi L/P, status, serta tanggal; ekspor seluruh siswa (tanpa arsip) aman dari formula injection.

**Akademik**

- Penempatan siswa: satu siswa satu kelas per tahun ajaran, dengan status (aktif, selesai, pindah) yang bisa diubah tanpa menghapus riwayat.
- Penugasan guru: kombinasi guru × kelas × mapel × tahun ajaran.
- Kalender akademik: hari libur, ujian, kegiatan, dan rapat per tahun ajaran.
- Jadwal pelajaran: kelas × mapel × guru × hari × jam, dengan penolakan bentrokan jam kelas maupun guru.
- Absensi harian: hadir, sakit, izin, alpa; menyimpan ulang memperbarui catatan.
- Kenaikan kelas massal (`/school/promotions`): pindahkan satu kelas ke tahun berikutnya atau nyatakan lulus; pilihan awal mengikuti keputusan rapor semester 2. Selama tahun asal masih berjalan, siswa tetap ada di absensi dan nilai kelas lamanya.
- Nilai per asesmen dan semester dengan nilai maksimum yang bisa diatur.
- Bobot nilai per mata pelajaran (tugas, praktik, UTS, UAS). Jenis yang belum ada nilainya tidak ikut dihitung dan ditandai di rapor; tanpa bobot, nilai akhir adalah rata-rata biasa.
- Kebijakan kunci nilai per sekolah (`grade_lock_after_days`): setelah N hari sejak tanggal asesmen guru tidak dapat mengubah nilai langsung; admin/tata usaha tetap dapat, dan setiap perubahan tercatat di audit log. Kosong = tanpa kunci.
- Koreksi nilai terkunci (`/school/grade-corrections`): guru mengubah nilai di halaman Input Nilai dan menulis alasannya, lalu admin/tata usaha menyetujui atau menolak. Bila nilainya sudah berubah sejak diajukan, permintaan harus diajukan ulang.
- Laporan akademik: filter tahun ajaran/kelas, cetak, dan unduh CSV.
- Jenjang TK, SD, SMP, SMA, SMK, SLB, dan perguruan tinggi (atur di Profil Sekolah). Tingkat kelas mengikuti jenjang; mode perguruan tinggi memakai istilah mahasiswa, dosen, mata kuliah, dan KHS.
- Rapor per semester (`/school/report-cards`): KKM, predikat, capaian kompetensi, sikap, ekstrakurikuler, prestasi, ketidakhadiran, catatan wali kelas, dan keputusan akhir tahun. Cetak A4 per siswa atau satu kelas, unduh CSV, dan terbitkan ke portal. Wali kelas mengisi kelasnya sendiri; admin/tata usaha semua kelas. Rapor yang terbit terkunci: nilai yang berubah setelahnya ditandai, dan baru tampil di portal setelah rapor ditarik lalu diterbitkan lagi.
- KHS dan transkrip perguruan tinggi: SKS, huruf mutu, IPS, dan IPK. Skala huruf mutu dan KKM bawaan ada di `config/school.php`.
- Rekap absensi bulanan per kelas (`/school/attendance/recap`): jumlah hadir/sakit/izin/alpa tiap siswa, hari tercatat, dan persentase kehadiran; bisa dicetak/CSV.
- Audit log mencakup nilai, absensi, dan perubahan master data (siswa, guru, kelas, mapel, tahun ajaran) dengan diff sebelum → sesudah.
- Data yang sudah dipakai absensi, nilai, atau jadwal pelajaran tidak bisa dihapus.
- KRS (perguruan tinggi): mahasiswa memilih mata kuliah dalam batas SKS, dosen wali menyetujui atau mengembalikan, lalu KRS dicetak. KRS yang disetujui menentukan daftar nilai; mahasiswa tanpa KRS mengikuti paket kelasnya.

**Administrasi**

- Pengumuman (`/school/announcements`): untuk semua anggota, guru dan staf saja, atau siswa dan wali saja, dengan tanggal tayang dan tanggal berakhir. Tampil di dasbor dan portal.
- Tagihan & pembayaran (`/school/invoices`): SPP bulanan atau tagihan sekali bayar untuk satu kelas atau satu sekolah, cicilan, kuitansi bernomor, tunggakan, dan unduhan Excel. Pembayaran yang salah dibatalkan dengan alasan, tidak dihapus. Pembayaran dicatat petugas; belum ada pembayaran online.
- PPDB (`/ppdb`): formulir publik yang terbuka sesuai tanggal gelombang, cek hasil dengan nomor pendaftaran + tanggal lahir, verifikasi oleh petugas, dan pendaftar yang diterima dijadikan siswa dalam satu langkah. Tiap gelombang bisa meminta berkas (akta, kartu keluarga, pas foto, rapor; PDF/JPG/PNG, maks. 3 MB) yang dikirim bersama formulir atau menyusul. Berkas hanya bisa dibuka pengelola sekolah. Pendaftar yang mengisi email mendapat kabar saat mendaftar dan saat statusnya berubah.

**Portal siswa/wali**

- Akun anggota dapat ditautkan ke satu baris siswa (kolom “Akun portal” di Data Siswa) dengan peran `guardian`.
- Portal `/portal` menampilkan identitas siswa, ringkasan kehadiran, rata-rata nilai per mapel, jadwal kelas, rapor yang sudah diterbitkan, pengumuman, serta tagihan dan kuitansi — hanya untuk siswa yang tertaut ke akun tersebut. Mahasiswa juga mengisi KRS di sini.

**Lainnya**

- Autentikasi: login, register, logout, remember me, pembatasan percobaan login per akun (5 per menit) dan per jaringan (60 per menit).
- Antarmuka multibahasa (Indonesia, Inggris, Arab, Prancis, Mandarin) lewat pemilih bahasa di menu akun; cakupan terjemahan masih bertahap.
- Modul contoh (`/example/*`) sebagai referensi pola untuk developer; mati secara bawaan, nyalakan dengan `EXAMPLE_ENABLED=true`.
- Docker Compose siap pakai: app (PHP-FPM), nginx, node, MariaDB.

---

## Arsitektur

<p align="center">
  <img src="docs/diagrams/architecture.svg" alt="Arsitektur sistem" width="100%">
</p>

<p align="center">
  <a href="docs/diagrams/sistem-informasi-sekolah.drawio"><strong>Buka diagram di draw.io</strong></a>
  · 12 halaman: arsitektur, siklus request, autentikasi, alur akademik, perjalanan pengguna,
  flowchart end-to-end, nilai dan rapor, PPDB, tagihan, KRS, serta ERD akademik dan administrasi.
</p>

Lapisan utama:

1. **Klien** — React 19 + TypeScript, dirender melalui Inertia; state server diambil dengan
   TanStack Query, tabel dengan TanStack Table, komponen Radix/Base UI, styling Tailwind CSS v4.
2. **Edge** — Nginx meneruskan request ke PHP-FPM; aset dibangun Vite (dev server dengan HMR).
3. **Aplikasi** — Laravel 13: middleware (`HandleInertiaRequests`, `SetTenantContext`), routing
   dengan Gate, controller + FormRequest, service, repository (`itmm/easy-repository`), dan model
   Eloquent dengan trait `BelongsToTenant`.
4. **Data** — MariaDB sebagai basis data tenant; cache, queue, dan sesi memakai driver `database`.

---

## Alur & diagram

### Siklus request & resolusi tenant

<p align="center">
  <img src="docs/diagrams/request-lifecycle.svg" alt="Siklus request dan resolusi tenant" width="100%">
</p>

Setiap request melewati rantai yang sama: sesi → `auth` → `tenant.context` → Gate → controller →
service → model. Middleware `SetTenantContext` hanya membentuk konteks dari baris
`school_memberships` yang sah. Bila konteks tidak terbentuk, tidak ada data yang bisa dibaca dan
semua Gate bernilai `false`.

### Autentikasi & onboarding sekolah

<p align="center">
  <img src="docs/diagrams/auth-onboarding.svg" alt="Autentikasi dan onboarding sekolah" width="100%">
</p>

Pendaftaran mandiri **tidak** menerima pilihan peran dan tidak mengaitkan akun ke sekolah mana pun.
Operator membuat sekolah dan admin pertama dengan `school:create-school`; setelah itu admin
mengundang anggota dari halaman Anggota Sekolah.

### Perjalanan pengguna

<p align="center">
  <img src="docs/diagrams/user-journey.svg" alt="Perjalanan pengguna end-to-end" width="100%">
</p>

### Alur bisnis akademik

<p align="center">
  <img src="docs/diagrams/academic-flow.svg" alt="Alur bisnis akademik" width="100%">
</p>

### Flowchart end-to-end

<p align="center">
  <img src="docs/diagrams/flowchart.svg" alt="Flowchart proses end-to-end" width="100%">
</p>

### Nilai, koreksi, dan rapor

<p align="center">
  <img src="docs/diagrams/grade-correction-flow.svg" alt="Alur nilai, koreksi nilai terkunci, dan rapor" width="100%">
</p>

### PPDB

<p align="center">
  <img src="docs/diagrams/admission-flow.svg" alt="Alur pendaftaran siswa baru" width="100%">
</p>

### Tagihan dan pembayaran

<p align="center">
  <img src="docs/diagrams/finance-flow.svg" alt="Alur tagihan, pembayaran, dan kuitansi" width="100%">
</p>

### KRS perguruan tinggi

<p align="center">
  <img src="docs/diagrams/course-selection-flow.svg" alt="Alur pengisian dan persetujuan KRS" width="100%">
</p>

### Model data (ERD)

<p align="center">
  <img src="docs/diagrams/erd.svg" alt="ERD data akademik" width="100%">
</p>

<p align="center">
  <img src="docs/diagrams/erd-administration.svg" alt="ERD PPDB, tagihan, pengumuman, dan riwayat" width="100%">
</p>

Seluruh tabel data sekolah membawa `school_id`
dengan foreign key ke `schools` dan dijaga global scope model.

---

## Peran & hak akses

Peran melekat pada **keanggotaan per sekolah**, bukan pada akun.

| Kemampuan | `admin` | `staff` | `teacher` | `guardian` |
|---|:--:|:--:|:--:|:--:|
| Lihat profil sekolah | ✅ | ✅ | ✅ | ✅ |
| Kelola profil sekolah | ✅ | ✅ | — | — |
| Master data (siswa, guru, kelas, mapel, tahun ajaran) | ✅ | ✅ | — | — |
| Penempatan siswa & penugasan guru | ✅ | ✅ | — | — |
| Kalender akademik & jadwal pelajaran | ✅ | ✅ | — | — |
| Absensi | ✅ | ✅ | ✅ (kelas yang ditugaskan) | — |
| Nilai | ✅ | ✅ | ✅ (pasangan kelas–mapel yang ditugaskan) | — |
| Rapor / KHS: isi, cetak, terbitkan | ✅ | ✅ | ✅ (kelas yang diwalikan) | Lihat dan cetak yang sudah terbit |
| Transkrip perguruan tinggi | ✅ | ✅ | — | — |
| Koreksi nilai terkunci | Memutuskan | Memutuskan | Mengajukan | — |
| Tagihan, PPDB, pengumuman, kenaikan kelas | ✅ | ✅ | — | — |
| Laporan akademik | ✅ | ✅ | — | — |
| Portal siswa (data siswa yang tertaut) | ✅ | ✅ | ✅ | ✅ |
| Undangan & kelola anggota | ✅ | — | — | — |

Gate yang dipakai route: `school.manage`, `school.academic`, `school.report`, `school.members` (khusus admin).

---

## Stack teknologi

| Lapisan | Teknologi |
|---|---|
| Backend | PHP 8.4, Laravel 13, `inertiajs/inertia-laravel` v2, `itmm/easy-repository`, Ziggy |
| Frontend | React 19, TypeScript 5.9 (strict), Inertia.js v2, Vite 8, Tailwind CSS v4 |
| Data & tabel | TanStack Query v5, TanStack Table v8, Radix UI / Base UI, Recharts |
| UI & i18n | `lucide-react`, `sonner`, `react-intl` (id/en/ar/fr/zh, switcher di menu user), `date-fns` |
| Database | MariaDB |
| Infrastruktur | Docker Compose (app PHP-FPM, nginx, node, mariadb) |
| Kualitas kode | PHPUnit 12, Laravel Pint, `tsc --noEmit` |

---

## Struktur proyek

```text
.
├── app/
│   ├── Console/Commands/        # school:demo, school:create-school, school:assign-member, school:backup
│   ├── Enums/                   # SchoolRole, AttendanceStatus, StudentStatus, ...
│   ├── Http/
│   │   ├── Controllers/         # Auth, Tenancy, Landing, Profile, Member, AuditLog,
│   │   │                        # MasterData, Enrollment, TeacherAssignment,
│   │   │                        # Attendance, Grade, Report, Example
│   │   ├── Middleware/          # HandleInertiaRequests, SetTenantContext
│   │   └── Requests/            # validasi per modul
│   ├── Models/Concerns/         # BelongsToTenant (global scope school_id)
│   ├── Providers/               # binding repository + definisi Gate
│   ├── Repositories/            # implementasi itmm/easy-repository (satu per modul)
│   ├── Services/                # satu service per modul (lihat Controllers di atas)
│   └── Support/                 # SchoolClock: tanggal operasional per zona waktu sekolah
├── config/landing.php           # sekolah yang ditampilkan di halaman depan publik
├── database/migrations/         # skema + migrasi tenantisasi
├── docs/
│   ├── diagrams/                # diagram SVG + berkas draw.io
│   ├── requirements/            # PRD
│   └── standard/                # standar backend, frontend, desain
├── resources/js/
│   ├── api/                     # klien HTTP + factory query key
│   ├── layouts/                 # layout auth & main
│   ├── pages/                   # halaman Inertia (auth, landing, profile, school, tenancy, example)
│   └── components/              # komponen UI bersama
├── routes/web.php               # seluruh route aplikasi
├── tests/Feature/               # Landing, Profile, Member, School/*, Auth, dll.
├── docker-compose.yml
└── docker.sh                    # pembungkus perintah Docker
```

---

## Menjalankan proyek

### Prasyarat

- Docker + Docker Compose v2.20 atau lebih baru
- Port host yang bebas: `8081` (app), `5174` (Vite), `3308` (MariaDB) — dapat diubah di `.env`

### Langkah

```bash
git clone https://github.com/sulaksana23/school-information-system.git
cd school-information-system
cp .env.example .env
```

Isi `DB_PASSWORD` di `.env` dengan kata sandi Anda sendiri; tanpa itu container tidak mau jalan.
Bila `id -u` bukan `1000`, sesuaikan juga `UID` dan `GID`. Lalu:

```bash
./docker.sh up                    # app, nginx, node, mariadb
./docker.sh artisan key:generate
./docker.sh artisan school:demo   # opsional: sekolah fiktif + akun tiap peran (--level=sd|smp|sma|pt)
```

Start pertama butuh beberapa menit karena membangun image, memasang dependensi, dan membuat tabel.
Pantau dengan `./docker.sh logs app`.

`school:demo` mengisi 36 siswa, jadwal, absensi empat minggu, nilai, tagihan, dan pendaftar, lalu menampilkan email dan
kata sandi untuk `admin`, `staff`, `teacher`, dan `guardian`. Perintah ini menolak jalan di production.

Aplikasi tersedia di **http://localhost:8081**.

### Mencetak rapor

1. Di **Profil Sekolah**, isi jenjang, kota, dan nama kepala sekolah.
2. Isi nilai di **Input Nilai** dan pilih semesternya.
3. Di **Rapor**, buka siswa untuk mengisi catatan, lalu cetak satu siswa atau satu kelas. Untuk PDF,
   pilih "Simpan sebagai PDF" pada dialog cetak.
4. Tekan **Terbitkan** agar rapor tampil di portal siswa.

Nilai akhir adalah rata-rata biasa dari asesmen semester itu, kecuali mata pelajarannya diberi bobot.
Mahasiswa tanpa KRS yang disetujui mengikuti paket mata kuliah kelasnya.

Untuk membangun ulang aset saat pengembangan:

```bash
./docker.sh npm run dev     # Vite dev server + HMR pada port 5174
./docker.sh npm run build   # build produksi ke public/build
```

### Memasang di server

```bash
git pull
./deploy.sh
```

Pada deploy pertama skrip menanyakan basis data, port, alamat aplikasi, dan akun SMTP. Setiap deploy
lalu menerapkan setelan produksi, memulai ulang aplikasi dengan kode baru, mencadangkan basis data, dan
menjalankan migrasi. Bila cadangan gagal, migrasi dibatalkan.

- Email undangan dan reset kata sandi baru terkirim setelah `MAIL_*` diisi. Coba dengan
  `./docker.sh artisan tinker --execute="Mail::raw('Tes', fn (\$m) => \$m->to('anda@example.test')->subject('Tes'));"`.
- HTTPS dipasang di reverse proxy milik server. Bila `APP_URL` diawali `https://`, skrip menyalakan
  cookie aman dan mempercayai proxy dari jaringan Docker (`TRUSTED_PROXIES`).

### Menghentikan

```bash
./docker.sh down            # hentikan & hapus container
./docker.sh logs [service]  # ikuti log (app/nginx/node/mariadb)
```

---

## Onboarding sekolah

Pendaftaran mandiri hanya membuat akun. Agar akun dapat mengakses sekolah, operator harus
menjalankan perintah berikut dari shell tepercaya:

```bash
# 1. Buat tenant sekolah (opsional: langsung tetapkan admin pertama)
docker exec sistem-informasi-sekolah-app php artisan school:create-school "SMA Negeri 1" \
  --member-email=admin@example.test

# 2. Tambahkan anggota lain beserta perannya
docker exec sistem-informasi-sekolah-app php artisan school:assign-member \
  admin@example.test admin --school-id=1

docker exec sistem-informasi-sekolah-app php artisan school:assign-member \
  guru@example.test teacher --school-id=1
```

Catatan:

- Tanpa `--school-id`, perintah hanya berjalan bila tepat satu sekolah ada.
- Keanggotaan baru berlaku pada request berikutnya.
- Akun yang sudah ada **tidak otomatis** menjadi anggota setelah migrasi tenantisasi; tetapkan
  lewat `school:assign-member` sampai saat itu pengguna melihat halaman `/no-school`.

---

## Perintah umum

| Kebutuhan | Perintah |
|---|---|
| Jalankan container | `./docker.sh up` |
| Shell di container app | `./docker.sh shell` |
| Artisan | `./docker.sh artisan <args>` |
| Composer | `./docker.sh composer <args>` |
| npm | `./docker.sh npm <args>` |
| Migrasi | `./docker.sh artisan migrate` |
| Reset + seed | `./docker.sh fresh` |
| Perbaiki permission storage | `./docker.sh permissions` |
| Uji backend | `docker exec sistem-informasi-sekolah-app php artisan test` |
| Code style PHP | `docker exec sistem-informasi-sekolah-app vendor/bin/pint` |
| Type-check frontend | `docker exec sistem-informasi-sekolah-node npx tsc --noEmit` |
| Daftar route | `./docker.sh artisan route:list --except-vendor` |
| Cadangan basis data | `./docker.sh artisan school:backup` |

### Cadangan basis data

`php artisan school:backup` menulis satu berkas `storage/backups/school-<waktu>.sql.gz`
(skema + isi tabel, digzip dan diverifikasi), lalu memangkas cadangan terlama setelah
`BACKUP_RETENTION` berkas (default 14). Perintah ini tidak butuh biner `mariadb-dump`
sehingga bisa dijalankan di dalam container app. `scripts/backup.sh` tetap tersedia
sebagai alternatif berbasis `mariadb-dump` untuk host.

```bash
./docker.sh artisan school:backup          # manual
./docker.sh artisan school:backup --keep=30
```

Cadangan harian sudah dijadwalkan di `routes/console.php` (`BACKUP_TIME`, default 02:00).
Di container produksi (`APP_ENV=production`) penjadwal berjalan otomatis, jadi cron tidak diperlukan.

Berkas pendaftar PPDB ikut disalin ke `storage/backups/admission-documents`. Berkas yang datanya sudah
dihapus dari aplikasi juga hilang dari salinan itu pada cadangan berikutnya.

Pemulihan: `gunzip -c storage/backups/<berkas>.sql.gz | mariadb -u root -p <database>`, lalu salin
`storage/backups/admission-documents` kembali ke `storage/app/private/`.
Salin hasilnya ke luar server untuk produksi; folder `storage/backups` tidak masuk repositori.

---

## Pengujian & kualitas kode

```bash
# Test backend (PHPUnit)
docker exec sistem-informasi-sekolah-app php artisan test

# Code style PHP (Pint)
docker exec sistem-informasi-sekolah-app vendor/bin/pint

# Type-check frontend (TypeScript strict)
docker exec sistem-informasi-sekolah-node npx tsc --noEmit
```

Test mencakup auth & reset kata sandi, verifikasi email, undangan anggota, halaman depan
publik (`Landing`), profil akun (`Profile`, termasuk akun tanpa keanggotaan), master data,
arsip/pulihkan siswa-guru, impor/ekspor siswa, kenaikan kelas, KRS, tagihan, PPDB, logo, bobot nilai, penempatan/penugasan, kalender akademik, jadwal
pelajaran, absensi (+ rekap bulanan), nilai (+ kunci nilai), laporan, rapor per semester, KHS & transkrip, portal siswa, kelola
anggota, audit log (nilai, absensi, master data), dan perintah cadangan — termasuk tanggal
operasional (`BusinessDateTest`), pemakaian ulang nomor unik
(`UniqueNumberReuseTest`), dan skala nilai per asesmen (`GradeAssessmentScaleTest`). Fokus khusus ada pada isolasi tenant dan otorisasi route
(`tests/Feature/School/TenantIsolationTest.php`): data sekolah lain tidak dapat dijangkau, guru
tidak dapat membuka route manajemen, dan akun tanpa keanggotaan diarahkan ke `/no-school`.

---

## Keamanan & isolasi tenant

- **Deny-by-default.** Tanpa konteks sekolah: query data sekolah mengembalikan nol baris, seluruh
  Gate gagal, dan request dialihkan ke `/no-school`.
- **Konteks per request.** `TenantContext` disimpan pada atribut `Request`, sehingga tidak bocor
  antar request maupun antar worker.
- **Sesi hanya menyimpan `current_school_id`**, dan nilai itu dipakai hanya bila masih cocok dengan
  keanggotaan yang sah.
- **Validasi server.** FormRequest membatasi rule `exists`/`unique` ke sekolah aktif; service
  memeriksa ulang kesetiaan tenant seluruh referensi sebelum menyimpan.
- **Tanpa peran dari input publik.** Role tidak diterima dari form register maupun request biasa.
- **Proteksi umum.** Password di-hash, CSRF aktif, sesi diregenerasi saat login, login/register
  dibatasi 5 percobaan per menit, ganti sekolah 10 per menit.
- **Zona waktu.** Timestamp disimpan UTC, tetapi tanggal operasional (absensi, tanggal asesmen,
  angka "hari ini" di dasbor) mengikuti `APP_BUSINESS_TIMEZONE` (default `Asia/Jakarta`) lewat
  `App\Support\SchoolClock`. Jadi pukul 06:30 WIB tanggal 5 sudah bisa mengisi absensi tanggal 5.
- **Nomor unik setelah hapus.** NIS/NISN/NIP dilepas saat siswa/guru di-soft delete (kolom
  `unique_owner` + unique index), sehingga nomor bisa dipakai lagi tanpa kehilangan riwayat; dua
  record hidup dengan nomor sama tetap ditolak database.

Untuk produksi: aktifkan HTTPS, backup rutin, batasi akses server, set `EXAMPLE_ENABLED=false`,
serta `APP_DEBUG=false` + `APP_ENV=production`.

---

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [PRD](docs/requirements/PRD-Sistem-Informasi-Sekolah.md) | Tujuan, cakupan MVP, peran, aturan bisnis, model tenant |
| [BACKEND-STANDARD](docs/standard/BACKEND-STANDARD.md) | Standar kode backend (route, service, repository, test) |
| [FRONTEND-STANDARD](docs/standard/FRONTEND-STANDARD.md) | Standar kode frontend (struktur, query key, tipe) |
| [DESIGN-STANDARD](docs/standard/DESIGN-STANDARD.md) | Standar tampilan, token warna, komponen |
| [Diagram draw.io](docs/diagrams/sistem-informasi-sekolah.drawio) | 12 halaman diagram yang dapat diedit |

---

## Lisensi

Dirilis di bawah [MIT License](LICENSE). Komponen antarmuka dari ReUI dan shadcn/ui juga berlisensi MIT; lihat [lisensi pihak ketiga](THIRD_PARTY_LICENSES.md).

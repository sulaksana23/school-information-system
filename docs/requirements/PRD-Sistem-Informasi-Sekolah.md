# PRD: Sistem Informasi Sekolah

| Field | Value |
|---|---|
| Status | Semua fitur pada §2 sudah berjalan di kode. Kebijakan sekolah (§8) perlu disepakati sebelum memakai data nyata |
| Versi | v1.0 |
| Tanggal | 01/01/2027 |
| Stack | Laravel, Inertia.js, React, TypeScript, MariaDB |
| Diagram | [Berkas draw.io](../diagrams/sistem-informasi-sekolah.drawio), 12 halaman |

## 1. Tujuan dan pengguna

Aplikasi menyatukan administrasi dan pencatatan akademik, dari pendaftaran siswa baru sampai rapor dan kenaikan kelas. Satu instalasi melayani beberapa sekolah, dan data tiap sekolah terpisah (§9). Jenjang yang didukung: TK, SD, SMP, SMA, SMK, SLB, dan perguruan tinggi.

| Pengguna | Kebutuhan utama |
|---|---|
| Administrator sekolah | Mengelola semua data, anggota, dan keputusan sekolah |
| Tata usaha | Mengelola data induk, tagihan, PPDB, dan pengumuman |
| Guru atau dosen | Mengisi absensi, nilai, dan rapor kelas yang diwalikan |
| Siswa dan wali | Melihat kehadiran, nilai, rapor, tagihan, dan pengumuman |
| Calon siswa | Mendaftar dan mengecek hasil tanpa akun |
| Operator server | Membuat sekolah, memasang aplikasi, dan menjaga cadangan |

## 2. Cakupan

| Kode | Modul | Yang tersedia |
|---|---|---|
| F-01 | Akun | Daftar, login, logout, reset kata sandi, profil, verifikasi email opsional |
| F-02 | Sekolah dan anggota | Profil, logo, undangan email, peran per sekolah, pemilih sekolah aktif |
| F-03 | Data induk | Siswa, guru, kelas, mata pelajaran, tahun ajaran; arsip dan pulihkan; impor dan ekspor siswa (Excel atau CSV) |
| F-04 | Penempatan dan penugasan | Siswa ke kelas, guru ke kelas dan mata pelajaran, per tahun ajaran |
| F-05 | Jadwal dan kalender | Jadwal pelajaran tanpa bentrok; libur, ujian, dan kegiatan |
| F-06 | Absensi | Hadir, sakit, izin, alpa per hari; rekap bulanan |
| F-07 | Nilai | Per asesmen dan semester, nilai maksimum, bobot per mata pelajaran, kunci nilai |
| F-08 | Koreksi nilai | Pengajuan guru dan persetujuan sekolah untuk nilai terkunci |
| F-09 | Rapor | Isian wali kelas, cetak A4 per siswa atau kelas, unduh CSV, terbit ke portal |
| F-10 | Perguruan tinggi | KRS dengan batas SKS, KHS, transkrip, IPS, dan IPK |
| F-11 | Kenaikan kelas | Naik, tinggal kelas, atau lulus untuk satu kelas sekaligus |
| F-12 | Tagihan | Sekali bayar atau bulanan, cicilan, kuitansi, tunggakan, unduh Excel |
| F-13 | PPDB | Gelombang, formulir publik, berkas, seleksi, kabar lewat email, jadikan siswa |
| F-14 | Pengumuman | Untuk semua, petugas, atau siswa dan wali, dengan tanggal tayang |
| F-15 | Portal siswa dan wali | Kehadiran, nilai, jadwal, rapor, tagihan, kuitansi, pengumuman, KRS |
| F-16 | Laporan dan riwayat | Laporan akademik (cetak, CSV), audit log dengan nilai sebelum dan sesudah |
| F-17 | Operasional | Cadangan `school:backup` harian, skrip `deploy.sh`, sekolah demo `school:demo` |

**Belum termasuk:** pembayaran online, pengingat tagihan atau absensi otomatis, perpustakaan, LMS, API untuk sistem luar, SSO, kunci nilai per semester, persetujuan dua tingkat, dan laporan gabungan antarsekolah.

## 3. Peran dan hak akses

Peran berlaku **per sekolah** (enum `SchoolRole` pada keanggotaan).

| Kemampuan | `admin` | `staff` | `teacher` | `guardian` |
|---|:--:|:--:|:--:|:--:|
| Anggota dan undangan | ✅ | — | — | — |
| Profil sekolah, data induk, penempatan, penugasan, jadwal | ✅ | ✅ | — | — |
| Tagihan, PPDB, pengumuman, kenaikan kelas | ✅ | ✅ | — | — |
| Absensi | ✅ | ✅ | Kelas yang ditugaskan | — |
| Nilai | ✅ | ✅ | Kelas dan mapel yang ditugaskan, sampai terkunci | — |
| Koreksi nilai terkunci | Memutuskan | Memutuskan | Mengajukan | — |
| Rapor atau KHS | ✅ | ✅ | Kelas yang diwalikan | Yang sudah terbit |
| KRS | ✅ | ✅ | Kelas yang diwalikan | Mengisi miliknya |
| Laporan akademik dan transkrip | ✅ | ✅ | — | — |
| Portal | ✅ | ✅ | ✅ | ✅ |

Portal hanya menampilkan data siswa yang ditautkan ke akun itu. Pendaftaran akun tidak menerima pilihan peran dan tidak memberi akses ke sekolah mana pun.

## 4. Alur dan aturan bisnis

Gambaran lengkap: [flowchart end-to-end](../diagrams/flowchart.svg).

### 4.1 Persiapan tahun ajaran

1. Petugas membuat tahun ajaran, guru, kelas, mata pelajaran, dan siswa. Hanya satu tahun ajaran aktif per sekolah.
2. Siswa ditempatkan di satu kelas per tahun ajaran.
3. Guru ditugaskan ke kelas dan mata pelajaran. Akun login guru ditautkan dari halaman Data Guru.
4. Jadwal yang bentrok untuk kelas atau guru ditolak.
5. Data yang sudah dipakai absensi, nilai, atau jadwal tidak bisa dihapus.

### 4.2 Absensi dan nilai

1. Menyimpan absensi siswa pada tanggal yang sama memperbarui catatan lama.
2. Nilai harus di antara 0 dan nilai maksimum. Baris kosong dilewati.
3. Nilai akhir memakai bobot bila mata pelajaran punya bobot; selain itu rata-rata biasa dalam persen. Jenis asesmen yang belum ada nilainya tidak ikut dihitung dan ditandai di rapor.
4. Setelah `grade_lock_after_days` hari sejak tanggal asesmen, guru tidak bisa menyimpan nilai langsung. Kosong berarti tanpa kunci.

### 4.3 Koreksi nilai dan rapor

Diagram: [nilai, koreksi, dan rapor](../diagrams/grade-correction-flow.svg).

1. Guru mengajukan nilai baru dengan alasan. Satu asesmen hanya boleh punya satu permintaan yang menunggu.
2. Admin atau staf menyetujui atau menolak. Penolakan wajib memakai alasan.
3. Persetujuan dibatalkan sistem bila nilai sudah berubah sejak diajukan, supaya nilai terbaru tidak tertimpa.
4. Rapor yang terbit disimpan sebagai salinan. Bila nilainya berubah kemudian, rapor ditandai dan baru berubah di portal setelah ditarik lalu diterbitkan lagi.

### 4.4 Perguruan tinggi

Diagram: [KRS](../diagrams/course-selection-flow.svg).

1. Mahasiswa memilih mata kuliah selama masa KRS dibuka. Batas SKS mengikuti IP semester sebelumnya; jadwal bentrok dan mata kuliah ganda ditolak.
2. Dosen wali, admin, atau staf menyetujui atau mengembalikan KRS. KRS tidak bisa diubah setelah ada nilai pada semester itu.
3. KRS yang disetujui menentukan daftar nilai. Mahasiswa tanpa KRS mengikuti paket kelasnya.

### 4.5 PPDB

Diagram: [PPDB](../diagrams/admission-flow.svg).

1. Formulir `/ppdb` terbuka hanya di antara tanggal buka dan tutup gelombang.
2. Pendaftar menerima nomor pendaftaran. Hasil dicek dengan nomor itu dan tanggal lahir.
3. Berkas (PDF, JPG, PNG, maksimal 3 MB) bisa disusulkan sampai ada keputusan dan hanya bisa dibuka petugas.
4. Urutan status: terkirim, terverifikasi, diterima atau ditolak, lalu menjadi siswa. Penerimaan di atas kuota ditolak sistem.
5. Pendaftar yang mengisi email mendapat kabar saat mendaftar dan saat statusnya berubah.

### 4.6 Tagihan

Diagram: [tagihan dan pembayaran](../diagrams/finance-flow.svg).

1. Tagihan dibuat untuk satu kelas atau seluruh siswa aktif, sekali bayar atau beberapa bulan. Tagihan yang sama tidak dibuat dua kali.
2. Pembayaran boleh dicicil dan tidak boleh melebihi sisa.
3. Pembayaran yang salah dibatalkan dengan alasan, tidak dihapus. Tagihan yang sudah dibayar tidak bisa dihapus.

### 4.7 Kenaikan kelas

Pilihan awal mengikuti keputusan rapor semester 2. Tahun tujuan harus dimulai setelah tahun asal, dan siswa yang sudah ditempatkan di tahun tujuan tidak dipindahkan lagi.

## 5. Data utama

Kolom dan relasi lengkap ada di [ERD akademik](../diagrams/erd.svg) dan [ERD administrasi](../diagrams/erd-administration.svg).

| Entitas | Isi | Aturan |
|---|---|---|
| `schools`, `school_logos` | Profil, jenjang, kebijakan nilai, logo | Satu logo per sekolah |
| `users`, `school_memberships`, `school_invitations` | Akun, peran per sekolah, undangan | Email unik; satu keanggotaan per akun per sekolah; undangan sekali pakai |
| `students`, `teachers` | Identitas, status, tautan akun | NIS, NISN, dan nomor pegawai unik per sekolah; bisa diarsipkan |
| `school_classes`, `subjects`, `academic_years` | Kelas, mapel (KKM, SKS, bobot), periode | Tingkat dan rombel, kode, serta nama unik per sekolah |
| `student_enrollments`, `teacher_assignments` | Penempatan dan penugasan | Satu penempatan per siswa per tahun; kombinasi penugasan unik |
| `lesson_schedules`, `academic_events` | Jadwal dan kalender | Tanpa bentrok |
| `attendances` | Status harian | Satu catatan per siswa per tanggal |
| `grades`, `grade_corrections` | Nilai dan permintaan koreksi | Satu nilai per siswa, mapel, semester, dan asesmen |
| `report_cards` | Isian wali kelas dan salinan rapor terbit | Satu per siswa per semester |
| `course_selections`, `course_selection_items` | KRS | Satu per mahasiswa per semester |
| `invoices`, `payments` | Tagihan dan pembayaran | Kuitansi bernomor; pembatalan tercatat |
| `admission_periods`, `admission_applications`, `admission_documents` | PPDB | Nomor pendaftaran unik; berkas di disk privat |
| `announcements` | Pengumuman | Penerima dan tanggal tayang |
| `audit_logs` | Riwayat perubahan | Nilai sebelum dan sesudah |

Seluruh tabel data sekolah membawa `school_id` yang dijaga global scope model (§9).

## 6. Antarmuka utama

| Route | Akses | Fungsi |
|---|---|---|
| `/`, `/ppdb` | Publik | Halaman depan sekolah dan pendaftaran siswa baru |
| `/login`, `/register`, `/forgot-password` | Publik | Akun |
| `/invitations/{token}` | Penerima undangan | Menerima keanggotaan |
| `/no-school` | Akun tanpa sekolah | Keterangan menunggu undangan |
| `/profile` | Semua akun | Nama, email, kata sandi |
| `/dashboard` | Anggota sekolah | Ringkasan, pengumuman, koreksi yang menunggu |
| `/portal` | Anggota sekolah | Data siswa yang tertaut; KRS di `/portal/course-selection` |
| `/school/profile` | Anggota sekolah | Profil; pengubahan hanya admin dan staf |
| `/school/members` | Admin | Anggota dan undangan |
| `/school/students`, `/teachers`, `/classes`, `/subjects`, `/academic-years` | Admin, staf | Data induk |
| `/school/enrollments`, `/teacher-assignments`, `/schedules`, `/academic-calendar`, `/promotions` | Admin, staf | Persiapan dan kenaikan kelas |
| `/school/attendance`, `/attendance/recap`, `/grades`, `/grade-corrections` | Admin, staf, guru | Absensi, nilai, dan koreksi |
| `/school/report-cards`, `/course-selections` | Admin, staf, wali kelas | Rapor atau KHS, dan KRS |
| `/school/invoices`, `/admissions`, `/announcements` | Admin, staf | Tagihan, PPDB, dan pengumuman |
| `/school/reports`, `/audit-logs` | Admin, staf | Laporan dan riwayat |

Semua form divalidasi di server. Route dijaga `auth`, `tenant.context`, dan Gate `can:`; service memeriksa ulang penugasan guru dan asal sekolah setiap data yang dikirim.

## 7. Kebutuhan non-fungsional

- **Keamanan:** kata sandi di-hash, form dilindungi CSRF, sesi diperbarui saat login. Percobaan login dibatasi 5 per menit per akun dan 60 per menit per jaringan. Form publik juga dibatasi.
- **Privasi:** berkas PPDB ada di disk privat. Server produksi wajib memakai HTTPS dan akses terbatas.
- **Waktu:** tanggal operasional mengikuti zona sekolah (`APP_BUSINESS_TIMEZONE`, bawaan `Asia/Jakarta`); timestamp disimpan dalam UTC.
- **Bahasa:** halaman dan pesan validasi berbahasa Indonesia; menu akun tersedia dalam lima bahasa.
- **Cadangan:** harian di container produksi. Salinan ke luar server disiapkan operator.
- **Email:** undangan, reset kata sandi, dan kabar PPDB membutuhkan SMTP.
- **Mutu:** PHPUnit, Pint, pemeriksaan TypeScript, dan build berjalan di CI untuk setiap perubahan.

## 8. Keputusan yang perlu disepakati sekolah

1. Format NIS dan nomor pegawai.
2. KKM, bobot nilai, dan skala huruf mutu.
3. Jumlah hari sebelum nilai terkunci, dan siapa yang menyetujui koreksi.
4. Peran kepala sekolah; sekarang belum ada peran khusus.
5. Syarat, kuota, dan berkas PPDB.
6. Lama penyimpanan data siswa dan berkas pendaftar.

## 9. Model multi-sekolah

### 9.1 Pemisahan data

- **Sekolah** = baris `schools`. **Keanggotaan** = baris `school_memberships` (akun, sekolah, peran). Satu akun boleh menjadi anggota beberapa sekolah.
- **Sekolah aktif** disimpan di sesi (`current_school_id`) dan dibentuk `SetTenantContext` pada setiap request, hanya dari keanggotaan yang sah. Tanpa sekolah aktif, kueri data sekolah kosong, semua Gate gagal, dan pengguna diarahkan ke `/no-school`.
- **Kueri** dibatasi `school_id` lewat global scope `BelongsToTenant`. Data baru otomatis ditandai sekolah aktif, dan data sekolah lain tidak bisa diubah atau dihapus.
- **Referensi** yang dikirim form diperiksa di validasi dan di service, sehingga ID dari sekolah lain ditolak.
- **Gate:** `school.manage`, `school.academic`, `school.report`, dan `school.members` (khusus admin), juga dipakai menu.

### 9.2 Menambah sekolah

1. Operator menjalankan `php artisan school:create-school {nama} [--member-email=]` untuk membuat sekolah dan admin pertama.
2. Admin mengundang anggota lain dari halaman Anggota Sekolah. Operator juga bisa memakai `php artisan school:assign-member {email} {peran} [--school-id=]`; `--school-id` wajib bila ada lebih dari satu sekolah.
3. Keanggotaan baru berlaku pada request berikutnya.

### 9.3 Migrasi data lama

Migrasi `2026_11_06_100002_tenantize_school_tables` membuat tenant awal (nama dari `TENANT_INITIAL_NAME`, default `Sekolah Utama`) dan mengaitkan seluruh data lama ke tenant itu — pemetaan tidak ambigu karena asumsi lama satu instalasi = satu sekolah. Kolom `users.role` (peran global) dihapus dan digantikan keanggotaan; **akun lama tidak otomatis jadi anggota** — operator harus menjalankan `school:assign-member` untuk tiap akun setelah migrate, sampai saat itu akses aplikasi akan menampilkan halaman `/no-school`. Nama sekolah awal diganti dari halaman Profil Sekolah.

### 9.4 Keterbatasan

- Sekolah baru hanya bisa dibuat dari perintah server.
- Halaman publik `/` dan `/ppdb` melayani satu sekolah per instalasi (`LANDING_SCHOOL_ID`, atau sekolah pertama).
- Pencabutan keanggotaan berlaku pada request berikutnya, tidak seketika.
- Belum ada laporan gabungan antarsekolah.

## 10. Kriteria siap dipakai

1. Seluruh tes dan build lolos di CI.
2. HTTPS aktif, SMTP diisi, dan `APP_DEBUG=false`.
3. Cadangan pernah dicoba dipulihkan di server lain.
4. Keputusan pada §8 sudah disepakati.
5. Satu kelas percobaan sudah melalui alur absensi, nilai, rapor, dan tagihan.

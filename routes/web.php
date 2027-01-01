<?php

use App\Http\Controllers\Admission\AdmissionController;
use App\Http\Controllers\Admission\PublicAdmissionController;
use App\Http\Controllers\Announcement\AnnouncementController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\AuditLog\AuditLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CourseSelection\CourseSelectionController;
use App\Http\Controllers\Enrollment\EnrollmentController;
use App\Http\Controllers\Finance\FinanceController;
use App\Http\Controllers\Grade\GradeController;
use App\Http\Controllers\GradeCorrection\GradeCorrectionController;
use App\Http\Controllers\Invitation\InvitationAcceptanceController;
use App\Http\Controllers\Invitation\InvitationController;
use App\Http\Controllers\Landing\LandingController;
use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Controllers\Member\MemberController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Promotion\PromotionController;
use App\Http\Controllers\Report\ReportCardController;
use App\Http\Controllers\Report\ReportController;
use App\Http\Controllers\Schedule\AcademicCalendarController;
use App\Http\Controllers\Schedule\LessonScheduleController;
use App\Http\Controllers\SchoolLogo\SchoolLogoController;
use App\Http\Controllers\TeacherAssignment\TeacherAssignmentController;
use App\Http\Controllers\Tenancy\TenantController;
use Illuminate\Support\Facades\Route;

// Halaman depan publik sekolah. Sengaja tanpa tombol login: admin/guru
// masuk lewat /login secara langsung.
Route::get('/', [LandingController::class, 'index'])->name('home');

// Logo sekolah dan pendaftaran siswa baru (PPDB/PMB) untuk umum.
Route::get('/school-logo/{id}', [SchoolLogoController::class, 'show'])->whereNumber('id')->name('school-logo.show');
// Awalan ketiga pada throttle memisahkan hitungan tiap rute. Tanpa itu Laravel memakai satu
// hitungan per IP, sehingga kiriman PPDB dari jaringan sekolah ikut mengunci halaman login.
Route::get('/ppdb', [PublicAdmissionController::class, 'index'])->name('admission.index');
Route::post('/ppdb', [PublicAdmissionController::class, 'store'])->middleware('throttle:30,10,admission.store:')->name('admission.store');
Route::post('/ppdb/documents', [PublicAdmissionController::class, 'documents'])->middleware('throttle:30,10,admission.documents:')->name('admission.documents');
Route::post('/ppdb/status', [PublicAdmissionController::class, 'status'])->middleware('throttle:10,1,admission.status:')->name('admission.status');

// Halaman penerimaan undangan anggota. Publik: tamu diarahkan masuk atau
// mendaftar dengan email undangan; tautan yang kedaluwarsa/dipakai ditolak.
Route::get('/invitations/{token}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}', [InvitationAcceptanceController::class, 'accept'])
    ->middleware(['auth', 'throttle:10,1,invitations.accept:'])->name('invitations.accept');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1,register.store:')
        ->name('register.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:5,1,password.email:')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:5,1,password.store:')
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    // Verifikasi email (opsional, lihat config/auth.php `verification.required`).
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1,verification.verify:'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1,verification.send:')->name('verification.send');

    // Konteks tenant butuh auth; logout + halaman "tanpa sekolah" + pembagantian
    // sekolah tetap bisa dilakukan tanpa keanggotaan yang sah.
    Route::get('/no-school', [TenantController::class, 'noSchool'])->name('tenant.no-school');
    Route::post('/tenancy/current', [TenantController::class, 'switchSchool'])
        ->middleware('throttle:10,1,tenant.current.store:')
        ->name('tenant.current.store');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Seluruh area aplikasi membutuhkan konteks sekolah aktif (keanggotaan sah,
    // lihat app/Http/Middleware/SetTenantContext.php). Bila verifikasi email
    // diwajibkan, area ini juga menuntut email terverifikasi.
    Route::middleware(['tenant.context', 'email.verified'])->group(function () {
        Route::get('/dashboard', [MasterDataController::class, 'dashboard'])->name('dashboard');

        // Profil akun milik user yang sedang login.
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'index'])->name('index');
            Route::put('/', [ProfileController::class, 'update'])->middleware('throttle:10,1,update:')->name('update');
            Route::put('/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:5,1,password.update:')->name('password.update');
        });

        // Profil sekolah: semua anggota sekolah boleh melihat, hanya
        // admin/staff (school.manage) yang boleh mengubah.
        Route::get('/school/profile', [MasterDataController::class, 'profile'])->name('school.profile.index');

        Route::middleware('can:school.manage')->prefix('school')->name('school.')->group(function () {
            Route::get('/master-data', [MasterDataController::class, 'masterData'])->name('master-data.index');
            Route::put('/profile', [MasterDataController::class, 'updateProfile'])->name('profile.update');
            Route::post('/profile/logo', [SchoolLogoController::class, 'store'])->middleware('throttle:10,1,profile.logo.store:')->name('profile.logo.store');
            Route::delete('/profile/logo', [SchoolLogoController::class, 'destroy'])->name('profile.logo.destroy');
            foreach (['students', 'teachers', 'classes', 'subjects', 'academic-years'] as $section) {
                Route::get('/'.$section, [MasterDataController::class, 'catalog'])->defaults('section', $section)->name($section.'.index');
            }
            Route::post('/catalog/{section}', [MasterDataController::class, 'storeCatalog'])->whereIn('section', ['students', 'teachers', 'classes', 'subjects', 'academic-years'])->name('catalog.store');
            Route::put('/catalog/{section}/{id}', [MasterDataController::class, 'updateCatalog'])->whereIn('section', ['students', 'teachers', 'classes', 'subjects', 'academic-years'])->whereNumber('id')->name('catalog.update');
            Route::delete('/catalog/{section}/{id}', [MasterDataController::class, 'destroyCatalog'])->whereIn('section', ['students', 'teachers', 'classes', 'subjects', 'academic-years'])->whereNumber('id')->name('catalog.destroy');

            // Arsip siswa/guru yang di-soft delete + pemulihan nomornya.
            Route::get('/catalog/{section}/archive', [MasterDataController::class, 'archiveCatalog'])->whereIn('section', ['students', 'teachers'])->name('catalog.archive');
            Route::post('/catalog/{section}/{id}/restore', [MasterDataController::class, 'restoreCatalog'])->whereIn('section', ['students', 'teachers'])->whereNumber('id')->name('catalog.restore');

            // Impor/ekspor data siswa (Excel atau CSV, `?format=csv`).
            Route::get('/students/export', [MasterDataController::class, 'exportStudents'])->name('students.export');
            Route::get('/students/import-template', [MasterDataController::class, 'studentImportTemplate'])->name('students.import-template');
            Route::post('/students/import', [MasterDataController::class, 'importStudents'])->middleware('throttle:10,1,students.import:')->name('students.import');

            Route::get('/enrollments', [EnrollmentController::class, 'index'])->name('enrollments.index');
            Route::post('/enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');
            Route::put('/enrollments/{id}', [EnrollmentController::class, 'update'])->whereNumber('id')->name('enrollments.update');
            Route::delete('/enrollments/{id}', [EnrollmentController::class, 'destroy'])->whereNumber('id')->name('enrollments.destroy');

            // Kenaikan kelas dan kelulusan satu kelas sekaligus.
            Route::get('/promotions', [PromotionController::class, 'index'])->name('promotions.index');
            Route::post('/promotions', [PromotionController::class, 'store'])->name('promotions.store');

            // Tagihan dan pembayaran.
            Route::get('/invoices', [FinanceController::class, 'index'])->name('invoices.index');
            Route::post('/invoices', [FinanceController::class, 'store'])->name('invoices.store');
            Route::get('/invoices/export', [FinanceController::class, 'export'])->name('invoices.export');
            Route::get('/invoices/{id}', [FinanceController::class, 'show'])->whereNumber('id')->name('invoices.show');
            Route::put('/invoices/{id}', [FinanceController::class, 'update'])->whereNumber('id')->name('invoices.update');
            Route::delete('/invoices/{id}', [FinanceController::class, 'destroy'])->whereNumber('id')->name('invoices.destroy');
            Route::post('/invoices/{id}/payments', [FinanceController::class, 'pay'])->whereNumber('id')->name('invoices.pay');
            Route::post('/payments/{id}/void', [FinanceController::class, 'void'])->whereNumber('id')->name('payments.void');
            Route::get('/payments/{id}/receipt', [FinanceController::class, 'receipt'])->whereNumber('id')->name('payments.receipt');

            // Penerimaan siswa/mahasiswa baru.
            Route::get('/admissions', [AdmissionController::class, 'index'])->name('admissions.index');
            Route::get('/admissions/export', [AdmissionController::class, 'export'])->name('admissions.export');
            Route::post('/admissions/periods', [AdmissionController::class, 'storePeriod'])->name('admissions.periods.store');
            Route::put('/admissions/periods/{id}', [AdmissionController::class, 'updatePeriod'])->whereNumber('id')->name('admissions.periods.update');
            Route::delete('/admissions/periods/{id}', [AdmissionController::class, 'destroyPeriod'])->whereNumber('id')->name('admissions.periods.destroy');
            Route::put('/admissions/{id}/status', [AdmissionController::class, 'decide'])->whereNumber('id')->name('admissions.decide');
            Route::post('/admissions/{id}/enroll', [AdmissionController::class, 'enroll'])->whereNumber('id')->name('admissions.enroll');
            Route::get('/admissions/{id}/documents/{documentId}', [AdmissionController::class, 'document'])->whereNumber(['id', 'documentId'])->name('admissions.document');
            Route::delete('/admissions/{id}', [AdmissionController::class, 'destroy'])->whereNumber('id')->name('admissions.destroy');

            // Pengumuman untuk dasbor dan portal.
            Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
            Route::put('/announcements/{id}', [AnnouncementController::class, 'update'])->whereNumber('id')->name('announcements.update');
            Route::delete('/announcements/{id}', [AnnouncementController::class, 'destroy'])->whereNumber('id')->name('announcements.destroy');

            Route::put('/grade-corrections/{id}', [GradeCorrectionController::class, 'review'])->whereNumber('id')->name('grade-corrections.review');

            Route::put('/course-selections/period', [CourseSelectionController::class, 'period'])->name('course-selections.period');

            Route::get('/teacher-assignments', [TeacherAssignmentController::class, 'index'])->name('teacher-assignments.index');
            Route::post('/teacher-assignments', [TeacherAssignmentController::class, 'store'])->name('teacher-assignments.store');
            Route::delete('/teacher-assignments/{id}', [TeacherAssignmentController::class, 'destroy'])->whereNumber('id')->name('teacher-assignments.destroy');
        });

        Route::middleware('can:school.academic')->prefix('school')->name('school.')->group(function () {
            Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
            Route::get('/attendance/recap', [AttendanceController::class, 'recap'])->name('attendance.recap');
            Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
            Route::get('/grades', [GradeController::class, 'index'])->name('grades.index');
            Route::post('/grades', [GradeController::class, 'store'])->name('grades.store');

            // Koreksi nilai terkunci: guru melihat permintaannya sendiri, pengelola melihat semua.
            Route::get('/grade-corrections', [GradeCorrectionController::class, 'index'])->name('grade-corrections.index');
            Route::post('/grade-corrections', [GradeCorrectionController::class, 'store'])->name('grade-corrections.store');

            // KRS (perguruan tinggi): dosen wali hanya untuk kelasnya
            // (diperiksa CourseSelectionService).
            Route::get('/course-selections', [CourseSelectionController::class, 'index'])->name('course-selections.index');
            Route::get('/course-selections/{enrollmentId}', [CourseSelectionController::class, 'show'])->whereNumber('enrollmentId')->name('course-selections.show');
            Route::put('/course-selections/{enrollmentId}', [CourseSelectionController::class, 'update'])->whereNumber('enrollmentId')->name('course-selections.update');
            Route::put('/course-selections/{enrollmentId}/review', [CourseSelectionController::class, 'review'])->whereNumber('enrollmentId')->name('course-selections.review');
            Route::get('/course-selections/{enrollmentId}/print', [CourseSelectionController::class, 'print'])->whereNumber('enrollmentId')->name('course-selections.print');

            // Rapor/KHS: pengelola untuk semua kelas, guru hanya untuk kelas
            // yang diwalikan (diperiksa ReportCardService).
            Route::get('/report-cards', [ReportCardController::class, 'index'])->name('report-cards.index');
            Route::post('/report-cards/publish', [ReportCardController::class, 'publish'])->name('report-cards.publish');
            Route::get('/report-cards/classes/{classId}/print', [ReportCardController::class, 'printClass'])->whereNumber('classId')->name('report-cards.print-class');
            Route::put('/report-cards/{enrollmentId}', [ReportCardController::class, 'update'])->whereNumber('enrollmentId')->name('report-cards.update');
            Route::get('/students/{id}/report-card', [ReportCardController::class, 'show'])->whereNumber('id')->name('report-card.show');
            Route::get('/students/{id}/report-card/print', [ReportCardController::class, 'printStudent'])->whereNumber('id')->name('report-card.print');
        });

        Route::middleware('can:school.manage')->get('/school/audit-logs', [AuditLogController::class, 'index'])->name('school.audit-logs.index');

        // Kalender akademik & jadwal pelajaran.
        Route::middleware('can:school.manage')->prefix('school')->name('school.')->group(function () {
            Route::get('/academic-calendar', [AcademicCalendarController::class, 'index'])->name('academic-calendar.index');
            Route::post('/academic-calendar', [AcademicCalendarController::class, 'store'])->name('academic-calendar.store');
            Route::put('/academic-calendar/{id}', [AcademicCalendarController::class, 'update'])->whereNumber('id')->name('academic-calendar.update');
            Route::delete('/academic-calendar/{id}', [AcademicCalendarController::class, 'destroy'])->whereNumber('id')->name('academic-calendar.destroy');

            Route::get('/schedules', [LessonScheduleController::class, 'index'])->name('schedules.index');
            Route::post('/schedules', [LessonScheduleController::class, 'store'])->name('schedules.store');
            Route::put('/schedules/{id}', [LessonScheduleController::class, 'update'])->whereNumber('id')->name('schedules.update');
            Route::delete('/schedules/{id}', [LessonScheduleController::class, 'destroy'])->whereNumber('id')->name('schedules.destroy');
        });

        // Portal siswa/wali: hanya menampilkan data siswa yang tertaut ke akun
        // yang sedang login (read-only).
        Route::get('/portal', [PortalController::class, 'index'])->name('portal.index');
        Route::get('/portal/report-card', [ReportCardController::class, 'printPortal'])->name('portal.report-card');
        Route::get('/portal/receipts/{id}', [FinanceController::class, 'portalReceipt'])->whereNumber('id')->name('portal.receipt');
        Route::get('/portal/course-selection', [CourseSelectionController::class, 'portal'])->name('portal.course-selection');
        Route::post('/portal/course-selection', [CourseSelectionController::class, 'portalStore'])->middleware('throttle:20,1,portal.course-selection.store:')->name('portal.course-selection.store');
        Route::get('/portal/course-selection/print', [CourseSelectionController::class, 'portalPrint'])->name('portal.course-selection.print');

        // Kelola anggota sekolah aktif — hanya admin.
        Route::middleware('can:school.members')->prefix('school/members')->name('school.members.')->group(function () {
            Route::get('/', [MemberController::class, 'index'])->name('index');
            Route::post('/', [MemberController::class, 'store'])->middleware('throttle:20,1,store:')->name('store');
            Route::put('/{id}', [MemberController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('/{id}', [MemberController::class, 'destroy'])->whereNumber('id')->name('destroy');

            // Undangan via email untuk akun yang belum terdaftar.
            Route::post('/invitations', [InvitationController::class, 'store'])->middleware('throttle:20,1,invitations.store:')->name('invitations.store');
            Route::delete('/invitations/{id}', [InvitationController::class, 'destroy'])->whereNumber('id')->name('invitations.destroy');
        });

        Route::middleware('can:school.report')->get('/school/reports', [ReportController::class, 'index'])->name('school.reports.index');
        Route::middleware('can:school.report')->get('/school/students/{id}/transcript', [ReportCardController::class, 'transcript'])->whereNumber('id')->name('school.transcript.show');
    });
});

// File mengembalikan lebih awal saat EXAMPLE_ENABLED=false, jadi muat di luar
// callback group. routes/example.php menerapkan middleware auth pada route-nya.
require __DIR__.'/example.php';

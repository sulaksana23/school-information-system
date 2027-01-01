<?php

namespace App\Console\Commands;

use App\Enums\AcademicEventType;
use App\Enums\AdmissionStatus;
use App\Enums\AnnouncementAudience;
use App\Enums\AssessmentCategory;
use App\Enums\AttendanceStatus;
use App\Enums\CourseSelectionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\SchoolLevel;
use App\Enums\SchoolRole;
use App\Enums\SchoolStatus;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPeriod;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\CourseSelection;
use App\Models\CourseSelectionItem;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\LessonSchedule;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use App\Services\Tenancy\TenantService;
use App\Support\SchoolClock;
use App\Support\Semester;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mengisi satu sekolah fiktif agar aplikasi bisa dicoba tanpa memasukkan data
 * satu per satu. Semua nama, nomor, dan alamat adalah rekaan.
 */
class DemoSchoolCommand extends Command
{
    public const SCHOOL_NAME = 'SMP Harapan Demo';

    private const TEACHERS = [
        'Ratna Prameswari', 'Agung Wiratama', 'Dian Lestari', 'Hendra Kusuma',
        'Maya Anggraini', 'Rudi Hartawan',
    ];

    /** Data per jenjang: nama, tingkat, usia di tingkat pertama, mata pelajaran (enam, sebanyak gurunya). */
    private const PRESETS = [
        'sd' => ['name' => 'SD Harapan Demo', 'grades' => [4, 5, 6], 'age' => 10, 'program' => null, 'subjects' => [
            'PAB' => 'Pendidikan Agama', 'BIN' => 'Bahasa Indonesia', 'MTK' => 'Matematika',
            'IPS' => 'Ilmu Pengetahuan Alam dan Sosial', 'SBD' => 'Seni Budaya', 'PJK' => 'Pendidikan Jasmani',
        ]],
        'smp' => ['name' => self::SCHOOL_NAME, 'grades' => [7, 8, 9], 'age' => 13, 'program' => null, 'subjects' => [
            'MTK' => 'Matematika', 'BIN' => 'Bahasa Indonesia', 'BIG' => 'Bahasa Inggris',
            'IPA' => 'Ilmu Pengetahuan Alam', 'IPS' => 'Ilmu Pengetahuan Sosial', 'SBD' => 'Seni Budaya',
        ]],
        'sma' => ['name' => 'SMA Harapan Demo', 'grades' => [10, 11, 12], 'age' => 16, 'program' => 'IPA', 'subjects' => [
            'MTK' => 'Matematika', 'BIN' => 'Bahasa Indonesia', 'BIG' => 'Bahasa Inggris',
            'FIS' => 'Fisika', 'KIM' => 'Kimia', 'BIO' => 'Biologi',
        ]],
        'pt' => ['name' => 'Universitas Harapan Demo', 'grades' => [1, 2, 3], 'age' => 19, 'program' => 'Informatika', 'subjects' => [
            'IF101' => 'Algoritma dan Pemrograman', 'IF102' => 'Matematika Diskrit', 'IF103' => 'Basis Data',
            'IF104' => 'Jaringan Komputer', 'IF105' => 'Rekayasa Perangkat Lunak', 'UN101' => 'Bahasa Inggris Akademik',
        ]],
    ];

    private const FIRST_NAMES = [
        ['Aditya', 'male'], ['Bella', 'female'], ['Cahya', 'male'], ['Dewi', 'female'],
        ['Eko', 'male'], ['Fitri', 'female'], ['Galih', 'male'], ['Hana', 'female'],
        ['Indra', 'male'], ['Jihan', 'female'], ['Kevin', 'male'], ['Laras', 'female'],
    ];

    private const LAST_NAMES = ['Pratama', 'Maharani', 'Saputra'];

    private const PERIODS = [['07:30', '08:50'], ['09:10', '10:30'], ['10:45', '12:05']];

    protected $signature = 'school:demo {--password= : Kata sandi semua akun demo (acak bila kosong)} {--level=smp : Jenjang: sd, smp, sma, atau pt}'; // NOSONAR: nama opsi, bukan kata sandi

    /** @var array{name: string, grades: list<int>, age: int, program: string|null, subjects: array<string, string>} */
    private array $preset = self::PRESETS['smp'];

    protected $description = 'Membuat sekolah demo berisi data fiktif dan satu akun untuk tiap peran';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Sekolah demo tidak dapat dibuat di production.');

            return self::FAILURE;
        }

        $level = (string) $this->option('level');
        if (! isset(self::PRESETS[$level])) {
            $this->error('Jenjang harus berupa '.implode(', ', array_keys(self::PRESETS)).'.');

            return self::FAILURE;
        }
        $this->preset = self::PRESETS[$level];

        $emails = array_map(fn (SchoolRole $role): string => "{$role->value}@demo.test", SchoolRole::cases());
        if (School::query()->where('name', $this->preset['name'])->exists() || User::query()->whereIn('email', $emails)->exists()) {
            $this->error('Sekolah atau akun demo sudah ada; tidak ada yang diubah.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: Str::password(12, symbols: false));
        $context = TenantContext::active();

        try {
            DB::transaction(fn () => $this->seed($password, $context, SchoolLevel::from($level)));
        } finally {
            $context->clear();
        }

        $this->info($this->preset['name'].' siap dipakai.');
        $this->table(['Peran', 'Email', 'Kata sandi'], array_map(
            fn (SchoolRole $role): array => [$role->label(), "{$role->value}@demo.test", $password],
            SchoolRole::cases(),
        ));

        return self::SUCCESS;
    }

    private function seed(string $password, TenantContext $context, SchoolLevel $level): void
    {
        $school = TenantService::createSchool($this->preset['name']);
        $school->update([
            'level' => $level, 'status' => SchoolStatus::SWASTA, 'accreditation' => 'A',
            'address' => 'Jalan Contoh No. 1', 'email' => 'info@demo.test',
            'headmaster_name' => 'Sri Wahyuni', 'city' => 'Kota Contoh', 'founded_year' => 1998,
            'description' => 'Sekolah fiktif untuk mencoba aplikasi.',
        ]);
        $context->set($school, SchoolRole::ADMIN);

        $users = [];
        $names = ['admin' => 'Admin Demo', 'staff' => 'Staf Demo', 'teacher' => self::TEACHERS[0], 'guardian' => 'Wali Demo'];
        foreach (SchoolRole::cases() as $role) {
            $user = User::query()->create([
                'name' => $names[$role->value], 'email' => "{$role->value}@demo.test", 'password' => $password,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            TenantService::assignMember($user->id, $school->id, $role);
            $users[$role->value] = $user;
        }

        $today = CarbonImmutable::parse(SchoolClock::today());
        $startYear = $today->month >= 7 ? $today->year : $today->year - 1;
        $year = AcademicYear::query()->create([
            'name' => $startYear.'/'.($startYear + 1), 'starts_at' => "{$startYear}-07-01",
            'ends_at' => ($startYear + 1).'-06-30', 'is_active' => true,
        ]);

        $teachers = collect(self::TEACHERS)->map(fn (string $name, int $i) => Teacher::query()->create([
            'user_id' => $i === 0 ? $users['teacher']->id : null,
            'employee_number' => sprintf('DEMO-G%03d', $i + 1), 'name' => $name,
            'email' => sprintf('guru%d@demo.test', $i + 1), 'status' => 'active',
        ]));
        $subjects = collect($this->preset['subjects'])
            ->map(fn (string $name, string $code) => Subject::query()->create([
                'code' => $code, 'name' => $name, 'credits' => $level->isCollege() ? 3 : null,
                'weight_task' => 40, 'weight_final' => 60,
            ]))
            ->values();

        foreach ($this->preset['grades'] as $classIndex => $grade) {
            $class = SchoolClass::query()->create([
                'name' => "Kelas {$grade}A", 'grade_level' => $grade, 'section' => 'A', 'study_program' => $this->preset['program'],
                'homeroom_teacher_id' => $teachers[$classIndex]->id,
            ]);
            $this->seedTimetable($class, $classIndex, $year, $subjects, $teachers);
            $this->seedStudents($class, $classIndex, $year, $subjects, $users, $today);
        }

        $nextYear = AcademicYear::query()->create([
            'name' => ($startYear + 1).'/'.($startYear + 2), 'starts_at' => ($startYear + 1).'-07-01',
            'ends_at' => ($startYear + 2).'-06-30', 'is_active' => false,
        ]);
        $this->seedInvoices($year, $users['staff'], $today);
        $this->seedAdmissions($nextYear, $today);
        if ($level->isCollege()) {
            $this->seedCourseSelections($school, $year);
        }

        foreach ([
            ['Pengambilan rapor semester 1', 'Rapor dibagikan di kelas masing-masing pukul 08.00. Wali yang berhalangan bisa melihatnya di portal.', AnnouncementAudience::ALL, true],
            ['Batas input nilai', 'Mohon lengkapi nilai semester ini sebelum rapor diterbitkan.', AnnouncementAudience::STAFF, false],
        ] as [$title, $body, $audience, $pinned]) {
            Announcement::query()->create([
                'title' => $title, 'body' => $body, 'audience' => $audience, 'is_pinned' => $pinned,
                'starts_on' => $today->toDateString(), 'ends_on' => $today->addDays(30)->toDateString(), 'created_by' => $users['admin']->id,
            ]);
        }

        foreach ([
            ['Rapat guru', AcademicEventType::MEETING, 3, 3],
            ['Asesmen tengah semester', AcademicEventType::EXAM, 10, 14],
            ['Pentas seni', AcademicEventType::ACTIVITY, 21, 21],
        ] as [$title, $type, $from, $to]) {
            AcademicEvent::query()->create([
                'academic_year_id' => $year->id, 'title' => $title, 'type' => $type,
                'starts_on' => $today->addDays($from)->toDateString(), 'ends_on' => $today->addDays($to)->toDateString(),
            ]);
        }
    }

    /** Pergeseran per kelas menjaga satu guru tidak mengajar dua kelas sekaligus. */
    private function seedTimetable($class, int $classIndex, $year, $subjects, $teachers): void
    {
        foreach ($subjects as $i => $subject) {
            TeacherAssignment::query()->create([
                'teacher_id' => $teachers[$i]->id, 'school_class_id' => $class->id,
                'subject_id' => $subject->id, 'academic_year_id' => $year->id,
            ]);
        }
        foreach (range(1, 5) as $day) {
            foreach (self::PERIODS as $period => [$from, $to]) {
                $i = ($day + $period + $classIndex * 2) % count($this->preset['subjects']);
                LessonSchedule::query()->create([
                    'academic_year_id' => $year->id, 'school_class_id' => $class->id,
                    'subject_id' => $subjects[$i]->id, 'teacher_id' => $teachers[$i]->id,
                    'day_of_week' => $day, 'starts_at' => $from, 'ends_at' => $to, 'room' => 'R-'.($classIndex + 1),
                ]);
            }
        }
    }

    private function seedStudents($class, int $classIndex, $year, $subjects, array $users, CarbonImmutable $today): void
    {
        foreach (self::FIRST_NAMES as $i => [$firstName, $gender]) {
            $number = $classIndex * count(self::FIRST_NAMES) + $i + 1;
            $student = Student::query()->create([
                'user_id' => $number === 1 ? $users['guardian']->id : null,
                'student_number' => sprintf('DEMO-%03d', $number),
                'name' => $firstName.' '.self::LAST_NAMES[$classIndex], 'gender' => $gender,
                'birth_date' => ($today->year - $this->preset['age'] - $classIndex).sprintf('-%02d-15', $i + 1), 'status' => 'active',
            ]);
            $enrollment = StudentEnrollment::query()->create([
                'student_id' => $student->id, 'school_class_id' => $class->id, 'academic_year_id' => $year->id,
                'enrolled_at' => $year->starts_at, 'status' => EnrollmentStatus::ACTIVE,
            ]);

            for ($back = 0; $back < 28; $back++) {
                $date = $today->subDays($back);
                if ($date->isWeekend() || $date->lt($year->starts_at)) {
                    continue;
                }
                $status = match (($number * 7 + $back * 5) % 23) {
                    0 => AttendanceStatus::SICK,
                    1 => AttendanceStatus::EXCUSED,
                    2 => AttendanceStatus::ABSENT,
                    default => AttendanceStatus::PRESENT,
                };
                Attendance::query()->create([
                    'student_enrollment_id' => $enrollment->id, 'attendance_date' => $date->toDateString(),
                    'status' => $status, 'recorded_by' => $users['teacher']->id,
                ]);
            }
            // Semester 1 selalu terisi; semester 2 menyusul setelah berjalan dua pekan.
            $second = CarbonImmutable::parse(Semester::secondStartsAt($year));
            $dates = [1 => $second->subDays(20)->min($today)->max($year->starts_at)];
            if ($today->gte($second->addDays(14))) {
                $dates[2] = $today;
            }
            foreach ($dates as $semester => $date) {
                foreach ($subjects as $s => $subject) {
                    foreach (['Tugas 1', 'Ujian Akhir'] as $a => $assessment) {
                        Grade::query()->create([
                            'student_enrollment_id' => $enrollment->id, 'subject_id' => $subject->id, 'semester' => $semester,
                            'assessment_name' => $assessment, 'category' => $a === 0 ? AssessmentCategory::TASK : AssessmentCategory::FINAL,
                            'assessment_date' => $date->subDays(7 - $a * 7)->max($year->starts_at)->toDateString(),
                            'score' => 68 + ($number * 5 + $s * 7 + $a * 11 + $semester * 3) % 31, 'max_score' => 100,
                            'recorded_by' => $users['teacher']->id,
                        ]);
                    }
                }
            }
        }
    }

    /** Tiga bulan terakhir: bulan lama lunas, bulan lalu sebagian, bulan ini belum dibayar. */
    private function seedInvoices($year, User $staff, CarbonImmutable $today): void
    {
        $receipt = 0;
        foreach (StudentEnrollment::query()->where('academic_year_id', $year->id)->get() as $i => $enrollment) {
            foreach ([2, 1, 0] as $back) {
                $month = $today->startOfMonth()->subMonths($back);
                $period = $month->toDateString();
                $invoice = Invoice::query()->create([
                    'student_id' => $enrollment->student_id, 'academic_year_id' => $year->id, 'title' => 'SPP', 'period' => $period,
                    'amount' => 250000, 'due_on' => $month->day(10)->toDateString(),
                    'active_key' => Invoice::keyFor($enrollment->student_id, 'SPP', $period),
                ]);
                $paid = match (true) {
                    $back === 2 => 250000,
                    $back === 1 => $i % 3 === 0 ? 100000 : 250000,
                    default => 0,
                };
                if ($paid > 0) {
                    Payment::query()->create([
                        'invoice_id' => $invoice->id, 'receipt_sequence' => ++$receipt, 'amount' => $paid, 'paid_on' => $month->day(8)->toDateString(),
                        'method' => PaymentMethod::CASH, 'received_by' => $staff->id,
                    ]);
                }
            }
        }
    }

    private function seedAdmissions($nextYear, CarbonImmutable $today): void
    {
        $period = AdmissionPeriod::query()->create([
            'academic_year_id' => $nextYear->id, 'name' => 'Gelombang 1', 'opens_on' => $today->subDays(7)->toDateString(),
            'closes_on' => $today->addDays(60)->toDateString(), 'quota' => 60, 'description' => 'Pendaftaran tidak dipungut biaya.',
            'documents' => ['birth_certificate', 'family_card', 'photo'],
        ]);
        foreach ([['Nadia Contoh', 'female', AdmissionStatus::SUBMITTED], ['Omar Contoh', 'male', AdmissionStatus::VERIFIED], ['Putri Contoh', 'female', AdmissionStatus::ACCEPTED]] as $i => [$name, $gender, $status]) {
            AdmissionApplication::query()->create([
                'admission_period_id' => $period->id, 'registration_number' => sprintf('DEMO-%d-%03d', $period->id, $i + 1), 'name' => $name, 'gender' => $gender,
                'birth_date' => ($today->year - $this->preset['age'] + 1).'-03-15', 'previous_school' => 'Sekolah Contoh', 'study_program' => $this->preset['program'],
                'guardian_name' => 'Wali Contoh', 'phone' => '080000000000', 'address' => 'Jalan Contoh No. 2', 'status' => $status,
            ]);
        }
    }

    /** KRS semester 2: satu disetujui, satu menunggu, sisanya belum mengisi. */
    private function seedCourseSelections(School $school, $year): void
    {
        $school->forceFill(['course_selection_semester' => 2])->save();
        $enrollments = StudentEnrollment::query()->where('academic_year_id', $year->id)->orderBy('id')->skip(1)->take(2)->get();
        foreach ($enrollments as $i => $enrollment) {
            $selection = CourseSelection::query()->create([
                'student_enrollment_id' => $enrollment->id, 'semester' => 2,
                'status' => $i === 0 ? CourseSelectionStatus::APPROVED : CourseSelectionStatus::SUBMITTED, 'submitted_at' => now(),
            ]);
            foreach (TeacherAssignment::query()->where('school_class_id', $enrollment->school_class_id)->pluck('subject_id') as $subjectId) {
                CourseSelectionItem::query()->create([
                    'course_selection_id' => $selection->id, 'school_class_id' => $enrollment->school_class_id, 'subject_id' => $subjectId,
                ]);
            }
        }
    }
}

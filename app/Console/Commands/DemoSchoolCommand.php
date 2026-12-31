<?php

namespace App\Console\Commands;

use App\Enums\AcademicEventType;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\SchoolLevel;
use App\Enums\SchoolRole;
use App\Enums\SchoolStatus;
use App\Models\AcademicEvent;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Grade;
use App\Models\LessonSchedule;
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

    private const SUBJECTS = [
        'MTK' => 'Matematika', 'BIN' => 'Bahasa Indonesia', 'BIG' => 'Bahasa Inggris',
        'IPA' => 'Ilmu Pengetahuan Alam', 'IPS' => 'Ilmu Pengetahuan Sosial', 'SBD' => 'Seni Budaya',
    ];

    private const FIRST_NAMES = [
        ['Aditya', 'male'], ['Bella', 'female'], ['Cahya', 'male'], ['Dewi', 'female'],
        ['Eko', 'male'], ['Fitri', 'female'], ['Galih', 'male'], ['Hana', 'female'],
        ['Indra', 'male'], ['Jihan', 'female'], ['Kevin', 'male'], ['Laras', 'female'],
    ];

    private const LAST_NAMES = ['Pratama', 'Maharani', 'Saputra'];

    private const PERIODS = [['07:30', '08:50'], ['09:10', '10:30'], ['10:45', '12:05']];

    protected $signature = 'school:demo {--password= : Kata sandi semua akun demo (acak bila kosong)}'; // NOSONAR: nama opsi, bukan kata sandi

    protected $description = 'Membuat sekolah demo berisi data fiktif dan satu akun untuk tiap peran';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Sekolah demo tidak dapat dibuat di production.');

            return self::FAILURE;
        }

        $emails = array_map(fn (SchoolRole $role): string => "{$role->value}@demo.test", SchoolRole::cases());
        if (School::query()->where('name', self::SCHOOL_NAME)->exists() || User::query()->whereIn('email', $emails)->exists()) {
            $this->error('Sekolah atau akun demo sudah ada; tidak ada yang diubah.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: Str::password(12, symbols: false));
        $context = TenantContext::active();

        try {
            DB::transaction(fn () => $this->seed($password, $context));
        } finally {
            $context->clear();
        }

        $this->info(self::SCHOOL_NAME.' siap dipakai.');
        $this->table(['Peran', 'Email', 'Kata sandi'], array_map(
            fn (SchoolRole $role): array => [$role->label(), "{$role->value}@demo.test", $password],
            SchoolRole::cases(),
        ));

        return self::SUCCESS;
    }

    private function seed(string $password, TenantContext $context): void
    {
        $school = TenantService::createSchool(self::SCHOOL_NAME);
        $school->update([
            'level' => SchoolLevel::SMP, 'status' => SchoolStatus::SWASTA, 'accreditation' => 'A',
            'address' => 'Jalan Contoh No. 1', 'email' => 'info@demo.test',
            'headmaster_name' => 'Sri Wahyuni', 'founded_year' => 1998,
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
        $subjects = collect(self::SUBJECTS)
            ->map(fn (string $name, string $code) => Subject::query()->create(['code' => $code, 'name' => $name]))
            ->values();

        foreach ([7, 8, 9] as $classIndex => $grade) {
            $class = SchoolClass::query()->create([
                'name' => "Kelas {$grade}A", 'grade_level' => $grade, 'section' => 'A',
                'homeroom_teacher_id' => $teachers[$classIndex]->id,
            ]);
            $this->seedTimetable($class, $classIndex, $year, $subjects, $teachers);
            $this->seedStudents($class, $classIndex, $year, $subjects, $users, $today);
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
                $i = ($day + $period + $classIndex * 2) % count(self::SUBJECTS);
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
                'birth_date' => ($today->year - 13 - $classIndex).sprintf('-%02d-15', $i + 1), 'status' => 'active',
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
            foreach ($subjects as $s => $subject) {
                foreach (['Tugas 1', 'Ulangan Harian 1'] as $a => $assessment) {
                    Grade::query()->create([
                        'student_enrollment_id' => $enrollment->id, 'subject_id' => $subject->id,
                        'assessment_name' => $assessment, 'assessment_date' => $today->subDays(14 - $a * 7)->max($year->starts_at)->toDateString(),
                        'score' => 68 + ($number * 5 + $s * 7 + $a * 11) % 31, 'max_score' => 100,
                        'recorded_by' => $users['teacher']->id,
                    ]);
                }
            }
        }
    }
}

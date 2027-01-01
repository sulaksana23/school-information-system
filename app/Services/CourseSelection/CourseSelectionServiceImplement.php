<?php

namespace App\Services\CourseSelection;

use App\Enums\CourseSelectionStatus;
use App\Models\CourseSelection;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\User;
use App\Repositories\CourseSelection\CourseSelectionRepository;
use App\Repositories\ReportCard\ReportCardRepository;
use App\Services\Tenancy\TenantContext;
use App\Support\GradeScale;
use App\Support\SchoolClock;
use App\Support\Semester;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

/**
 * KRS perguruan tinggi. Mahasiswa mengisi lewat portal selama masa pengisian;
 * dosen wali (atau admin/tata usaha) menyetujui atau mengembalikannya.
 */
class CourseSelectionServiceImplement extends Service
{
    public function __construct(
        protected CourseSelectionRepository $mainRepository,
        protected ReportCardRepository $reportCards,
    ) {}

    /** Daftar KRS untuk pengelola dan dosen wali. */
    public function page(User $user, array $filters): array
    {
        $this->ensureCollege();
        $teacher = $this->homeroomLimit($user);
        $classes = $this->mainRepository->classOptions($teacher?->id);
        $classId = isset($filters['school_class_id']) ? (int) $filters['school_class_id'] : null;
        abort_if($classId !== null && ! in_array($classId, array_column($classes, 'value'), true), 403);
        $open = $this->mainRepository->openSemester();
        $year = $this->mainRepository->activeYear();
        $semester = (int) ($filters['semester'] ?? $open ?? ($year === null ? 1 : Semester::forDate($year, SchoolClock::today())));
        $enrollments = $year === null ? collect() : $this->mainRepository->enrollments($year->id, $classId, $teacher?->id);
        $selections = $this->mainRepository->selections($enrollments->pluck('id')->all(), $semester);

        return [
            'year_name' => $year?->name, 'classes' => $classes, 'semesters' => Semester::options(),
            'selected_class' => $classId, 'selected_semester' => $semester, 'open_semester' => $open,
            'students' => $enrollments->map(function (StudentEnrollment $row) use ($selections) {
                $selection = $selections->get($row->id);

                return [
                    'enrollment_id' => $row->id, 'student_number' => $row->student->student_number, 'name' => $row->student->name,
                    'class_name' => $row->schoolClass->name,
                    'status' => $selection?->status->value, 'status_label' => $selection?->status->label() ?? 'Belum mengisi',
                    'courses' => $selection?->items->count() ?? 0,
                    'credits' => (int) ($selection?->items->sum(fn ($item) => $item->subject->credits ?? 0) ?? 0),
                ];
            })->all(),
        ];
    }

    public function setPeriod(?int $semester): void
    {
        $this->ensureCollege();
        $this->mainRepository->setOpenSemester($semester);
    }

    public function show(User $user, int $enrollmentId, int $semester): array
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->enrollment($enrollmentId) ?? abort(404);
        $this->authorizeReview($user, $enrollment);

        return [...$this->form($enrollment, $semester), 'mode' => 'review', 'is_open' => true];
    }

    public function portalPage(User $user): array
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->activeEnrollmentForUser($user->id);
        $open = $this->mainRepository->openSemester();
        if ($enrollment === null) {
            return ['mode' => 'student', 'linked' => false, 'is_open' => false];
        }
        $semester = $open ?? Semester::forDate($enrollment->academicYear, SchoolClock::today());

        return [...$this->form($enrollment, $semester), 'mode' => 'student', 'linked' => true, 'is_open' => $open !== null];
    }

    /** @param list<string> $keys kunci "kelas-matakuliah" */
    public function saveByStudent(User $user, array $keys, bool $submit): void
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->activeEnrollmentForUser($user->id) ?? abort(403);
        $semester = $this->mainRepository->openSemester();
        if ($semester === null) {
            throw ValidationException::withMessages(['record' => 'Masa pengisian KRS sedang ditutup.']);
        }
        $this->store($enrollment, $semester, $keys, $submit ? CourseSelectionStatus::SUBMITTED : CourseSelectionStatus::DRAFT);
    }

    public function saveByReviewer(User $user, int $enrollmentId, int $semester, array $keys): void
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->enrollment($enrollmentId) ?? abort(404);
        $this->authorizeReview($user, $enrollment);
        $this->store($enrollment, $semester, $keys, CourseSelectionStatus::SUBMITTED, true);
    }

    public function review(User $user, int $enrollmentId, int $semester, CourseSelectionStatus $status, ?string $note): void
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->enrollment($enrollmentId) ?? abort(404);
        $this->authorizeReview($user, $enrollment);

        DB::transaction(function () use ($user, $enrollmentId, $semester, $status, $note) {
            $selection = $this->mainRepository->selection($enrollmentId, $semester) ?? abort(404);
            if ($status === CourseSelectionStatus::APPROVED && $selection->status !== CourseSelectionStatus::SUBMITTED) {
                throw ValidationException::withMessages(['record' => 'Hanya KRS yang sudah diajukan yang bisa disetujui.']);
            }
            if ($status === CourseSelectionStatus::RETURNED) {
                if (! in_array($selection->status, [CourseSelectionStatus::SUBMITTED, CourseSelectionStatus::APPROVED], true)) {
                    throw ValidationException::withMessages(['record' => 'KRS ini belum diajukan.']);
                }
                $this->ensureUngraded($selection);
            }
            $this->mainRepository->review($selection, $status, $note, $user->id);
        });
    }

    public function printForPortal(User $user, int $semester): array
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->activeEnrollmentForUser($user->id) ?? abort(404);

        return $this->document($enrollment, $semester);
    }

    public function printForReviewer(User $user, int $enrollmentId, int $semester): array
    {
        $this->ensureCollege();
        $enrollment = $this->mainRepository->enrollment($enrollmentId) ?? abort(404);
        $this->authorizeReview($user, $enrollment);

        return $this->document($enrollment, $semester);
    }

    private function form(StudentEnrollment $enrollment, int $semester): array
    {
        $selection = $this->mainRepository->selection($enrollment->id, $semester);
        $offerings = $this->mainRepository->offerings($enrollment->academic_year_id);
        $limit = $this->creditLimit($enrollment, $semester);

        return [
            'semester' => $semester, 'semester_label' => Semester::label($semester), 'year_name' => $enrollment->academicYear->name,
            'student' => [
                'enrollment_id' => $enrollment->id, 'name' => $enrollment->student->name, 'student_number' => $enrollment->student->student_number,
                'class_name' => $enrollment->schoolClass->name, 'study_program' => $enrollment->schoolClass->study_program,
                'advisor' => $enrollment->schoolClass->homeroomTeacher?->name,
            ],
            'offerings' => $offerings,
            'selected' => $selection?->items->map(fn ($item) => $item->school_class_id.'-'.$item->subject_id)->all()
                // Saran awal: paket mata kuliah kelasnya sendiri.
                ?? array_values(array_column(array_filter($offerings, fn (array $row) => $row['school_class_id'] === $enrollment->school_class_id), 'key')),
            'status' => $selection?->status->value, 'status_label' => $selection?->status->label() ?? 'Belum mengisi',
            'note' => $selection?->note,
            'editable' => $selection === null || $selection->status->isEditable(),
            'credit_limit' => $limit['credits'], 'previous_gpa' => $limit['gpa'],
        ];
    }

    private function store(StudentEnrollment $enrollment, int $semester, array $keys, CourseSelectionStatus $status, bool $byReviewer = false): void
    {
        $offerings = collect($this->mainRepository->offerings($enrollment->academic_year_id))->keyBy('key');
        $chosen = collect($keys)->unique()->map(fn (string $key) => $offerings->get($key));
        if ($chosen->contains(null)) {
            throw ValidationException::withMessages(['courses' => 'Ada mata kuliah yang sudah tidak dibuka. Muat ulang halaman lalu pilih lagi.']);
        }
        $duplicate = $chosen->duplicates('subject_id')->keys()->first();
        if ($duplicate !== null) {
            throw ValidationException::withMessages(['courses' => "{$chosen[$duplicate]['subject']} dipilih di lebih dari satu kelas."]);
        }
        $limit = $this->creditLimit($enrollment, $semester)['credits'];
        $credits = $chosen->sum('credits');
        if ($credits > $limit) {
            throw ValidationException::withMessages(['courses' => "Jumlah SKS {$credits} melebihi batas {$limit} SKS."]);
        }
        $this->ensureNoClash($chosen->values()->all());

        DB::transaction(function () use ($enrollment, $semester, $chosen, $status, $byReviewer) {
            $selection = $this->mainRepository->selection($enrollment->id, $semester);
            if ($selection !== null && ! $selection->status->isEditable() && ! ($byReviewer && $selection->status === CourseSelectionStatus::SUBMITTED)) {
                throw ValidationException::withMessages(['record' => 'KRS yang sudah diajukan atau disetujui tidak bisa diubah. Minta dosen wali mengembalikannya dulu.']);
            }
            if ($selection === null || $selection->status === CourseSelectionStatus::RETURNED) {
                $this->ensureUngraded($selection ?? new CourseSelection(['student_enrollment_id' => $enrollment->id, 'semester' => $semester]));
            }
            $this->mainRepository->save($enrollment->id, $semester, $chosen->values()->all(), $status);
        });
    }

    /** Mengubah KRS setelah ada nilai membuat nilai itu lepas dari daftar kelasnya. */
    private function ensureUngraded(CourseSelection $selection): void
    {
        if ($this->mainRepository->hasGrades($selection)) {
            throw ValidationException::withMessages(['record' => 'KRS tidak bisa diubah karena mahasiswa ini sudah memiliki nilai pada semester tersebut.']);
        }
    }

    private function ensureNoClash(array $courses): void
    {
        $slots = [];
        foreach ($courses as $course) {
            foreach ($course['schedule'] as $slot) {
                foreach ($slots as $other) {
                    if ($other['day_of_week'] === $slot['day_of_week'] && $slot['starts_at'] < $other['ends_at'] && $other['starts_at'] < $slot['ends_at']) {
                        throw ValidationException::withMessages(['courses' => "Jadwal {$course['subject']} bentrok dengan {$other['subject']} ({$slot['day_label']} {$slot['starts_at']}–{$slot['ends_at']})."]);
                    }
                }
                $slots[] = [...$slot, 'subject' => $course['subject']];
            }
        }
    }

    /**
     * Batas SKS mengikuti IP semester terakhir sebelum semester ini.
     *
     * @return array{credits: int, gpa: float|null}
     */
    private function creditLimit(StudentEnrollment $enrollment, int $semester): array
    {
        $period = $enrollment->academicYear->starts_at->format('Y-m-d').'#'.$semester;
        $previous = collect($this->reportCards->studyHistory($enrollment->student_id))->filter(fn (array $row) => $row['period'] < $period && $row['credits'] !== null);
        $last = $previous->where('period', $previous->max('period'));
        $credits = $last->sum('credits');
        if ($credits === 0) {
            return ['credits' => (int) config('school.first_semester_credits'), 'gpa' => null];
        }
        $gpa = round($last->sum(fn (array $row) => $row['credits'] * GradeScale::letter($row['average'])['points']) / $credits, 2);
        foreach ((array) config('school.credit_limits') as [$minimum, $limit]) {
            if ($gpa >= $minimum) {
                return ['credits' => (int) $limit, 'gpa' => $gpa];
            }
        }

        return ['credits' => 0, 'gpa' => $gpa];
    }

    private function document(StudentEnrollment $enrollment, int $semester): array
    {
        $form = $this->form($enrollment, $semester);
        abort_if($form['status'] === null, 404);
        $courses = array_values(array_filter($form['offerings'], fn (array $row) => in_array($row['key'], $form['selected'], true)));

        return [
            'school' => $this->reportCards->schoolProfile(), 'student' => $form['student'], 'year_name' => $form['year_name'],
            'semester_label' => $form['semester_label'], 'status' => $form['status'], 'status_label' => $form['status_label'], 'courses' => $courses,
            'total_credits' => array_sum(array_column($courses, 'credits')), 'credit_limit' => $form['credit_limit'],
            'printed_on' => SchoolClock::today(),
        ];
    }

    private function ensureCollege(): void
    {
        abort_unless((bool) TenantContext::active()->school()?->level?->isCollege(), 404);
    }

    /** Dosen wali hanya melihat kelasnya; pengelola melihat semuanya (null). */
    private function homeroomLimit(User $user): ?Teacher
    {
        if (TenantContext::active()->role()?->canManage()) {
            return null;
        }

        return $this->reportCards->teacherForUser($user->id) ?? abort(403);
    }

    private function authorizeReview(User $user, StudentEnrollment $enrollment): void
    {
        $teacher = $this->homeroomLimit($user);
        abort_if($teacher !== null && $enrollment->schoolClass->homeroom_teacher_id !== $teacher->id, 403);
    }
}

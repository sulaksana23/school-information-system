<?php

namespace App\Services\ReportCard;

use App\Enums\AttitudeGrade;
use App\Enums\ReportDecision;
use App\Models\ReportCard;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Repositories\ReportCard\ReportCardRepository;
use App\Services\Tenancy\TenantContext;
use App\Support\GradeScale;
use App\Support\SchoolClock;
use App\Support\Semester;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

/**
 * Rapor (TK-SMA/SMK) dan KHS (perguruan tinggi) per semester: nilai akhir,
 * kehadiran, peringkat, isian wali kelas, penerbitan, dan data cetak.
 *
 * Admin/tata usaha menangani semua kelas; guru hanya kelas yang diwalikan.
 */
class ReportCardServiceImplement extends Service
{
    public function __construct(protected ReportCardRepository $mainRepository) {}

    /** Daftar siswa satu kelas beserta kelengkapan rapornya. */
    public function classPage(User $user, array $filters): array
    {
        $years = $this->mainRepository->yearOptions();
        $yearId = (int) ($filters['academic_year_id'] ?? collect($years)->firstWhere('active', true)['value'] ?? $years[0]['value'] ?? 0);
        abort_if($yearId && ! $this->hasOption($years, $yearId), 404);

        $classes = $yearId ? $this->accessibleClasses($user, $yearId) : [];
        $classId = (int) ($filters['school_class_id'] ?? $classes[0]['value'] ?? 0);
        abort_if($classId && ! $this->hasOption($classes, $classId), 403);

        $semester = (int) ($filters['semester'] ?? ($classId ? $this->mainRepository->latestGradedSemester($yearId, $classId) : null) ?? 1);
        $averages = $classId ? $this->mainRepository->classSubjectAverages($classId, $yearId, $semester) : [];
        $enrollments = $classId ? $this->mainRepository->classEnrollments($classId, $yearId) : collect();
        $records = $this->mainRepository->reportCards($enrollments->pluck('id')->all(), $semester);

        return [
            'years' => $years, 'classes' => $classes, 'semesters' => Semester::options(),
            'selected_year' => $yearId ?: null, 'selected_class' => $classId ?: null, 'selected_semester' => $semester,
            'students' => $enrollments->map(function (StudentEnrollment $row) use ($averages, $records) {
                $record = $records->get($row->id);

                return [
                    'student_id' => $row->student_id,
                    'student_number' => $row->student->student_number,
                    'name' => $row->student->name,
                    'subjects' => count($averages[$row->id] ?? []),
                    'average' => $this->mean($averages[$row->id] ?? []),
                    'rank' => $this->rank($averages, $row->id),
                    'has_note' => filled($record?->homeroom_note),
                    'decision_label' => $record?->decision?->label(),
                    'published_at' => SchoolClock::display($record?->published_at, 'Y-m-d'),
                ];
            })->all(),
        ];
    }

    public function page(User $user, int $studentId, ?int $yearId, ?int $semester): array
    {
        $student = $this->mainRepository->student($studentId);
        abort_if($student === null, 404);

        $years = $this->mainRepository->yearsForStudent($studentId);
        $yearId ??= isset($years[0]) ? (int) $years[0]['value'] : null;
        abort_if($yearId !== null && ! $this->hasOption($years, $yearId), 404);

        $enrollment = $yearId === null ? null : $this->mainRepository->enrollment($studentId, $yearId);
        $this->authorizeEnrollment($user, $enrollment);

        $common = [
            'years' => $years, 'selected_year' => $yearId, 'semesters' => Semester::options(),
            'attitude_options' => AttitudeGrade::options(), 'decision_options' => ReportDecision::options(),
            'enrolled' => $enrollment !== null,
            'generated_at' => SchoolClock::display(now()),
        ];
        if ($enrollment === null) {
            return [...$common, 'selected_semester' => $semester ?? 1, 'school' => $this->mainRepository->schoolProfile(),
                'student' => $this->studentData($student), 'subjects' => [], 'enrollment_id' => null, 'record' => null];
        }

        $semester ??= $this->mainRepository->latestGradedSemester($yearId, null, $enrollment->id) ?? 1;

        return [...$common, 'selected_semester' => $semester, 'enrollment_id' => $enrollment->id,
            ...$this->document($enrollment, $semester)];
    }

    /** @return list<array<string, mixed>> */
    public function printStudent(User $user, int $studentId, int $yearId, int $semester): array
    {
        $enrollment = $this->mainRepository->enrollment($studentId, $yearId);
        abort_if($enrollment === null || $enrollment->student === null, 404);
        $this->authorizeEnrollment($user, $enrollment);

        return [$this->document($enrollment, $semester)];
    }

    /** @return list<array<string, mixed>> */
    public function printClass(User $user, int $classId, int $yearId, int $semester): array
    {
        $this->authorizeClass($user, $classId, $yearId);
        $averages = $this->mainRepository->classSubjectAverages($classId, $yearId, $semester);

        return $this->mainRepository->classEnrollments($classId, $yearId)
            ->map(fn (StudentEnrollment $row) => $this->document($row, $semester, $averages))->all();
    }

    /** Siswa/wali hanya dapat membuka rapor miliknya yang sudah diterbitkan. */
    public function printForPortal(User $user, int $yearId, int $semester): array
    {
        $student = $this->mainRepository->studentForUser($user->id);
        $enrollment = $student === null ? null : $this->mainRepository->enrollment($student->id, $yearId);
        $record = $enrollment === null ? null : $this->mainRepository->reportCard($enrollment->id, $semester);
        abort_if($record?->published_at === null, 404);

        return [$this->document($enrollment, $semester)];
    }

    public function save(User $user, int $enrollmentId, int $semester, array $data): StudentEnrollment
    {
        $enrollment = $this->mainRepository->enrollmentById($enrollmentId);
        abort_if($enrollment === null, 404);
        $this->authorizeEnrollment($user, $enrollment);
        if ($semester !== 2 && filled($data['decision'] ?? null)) {
            throw ValidationException::withMessages(['decision' => 'Keputusan akhir tahun hanya diisi pada rapor semester 2.']);
        }

        // Kunci yang bukan mapel siswa ini dan catatan kosong tidak disimpan.
        $subjectIds = array_column($this->mainRepository->assessments($enrollmentId, $semester), 'subject_id');
        $data['subject_notes'] = collect($data['subject_notes'] ?? [])
            ->filter(fn ($note, $id) => filled($note) && in_array((int) $id, $subjectIds, true))->all();
        $this->mainRepository->save($enrollmentId, $semester, $data, $user->id);

        return $enrollment;
    }

    public function publish(User $user, int $classId, int $yearId, int $semester, bool $published): int
    {
        $this->authorizeClass($user, $classId, $yearId);
        $enrollmentIds = $this->mainRepository->classEnrollments($classId, $yearId)->pluck('id')->all();
        if ($published) {
            // Rapor tanpa nilai tidak ikut diterbitkan.
            $graded = array_keys($this->mainRepository->classSubjectAverages($classId, $yearId, $semester));
            $enrollmentIds = array_values(array_intersect($enrollmentIds, $graded));
            if ($enrollmentIds === []) {
                throw ValidationException::withMessages(['record' => 'Belum ada nilai pada semester ini, jadi rapor belum bisa diterbitkan.']);
            }
        }

        return $this->mainRepository->setPublished($enrollmentIds, $semester, $published, $user->id);
    }

    /** Transkrip kumulatif; mata kuliah yang diulang memakai nilai terbaik. */
    public function transcript(int $studentId): array
    {
        abort_unless($this->isCollege(), 404);
        $student = $this->mainRepository->student($studentId);
        abort_if($student === null, 404);

        $courses = $this->bestCourses($this->mainRepository->studyHistory($studentId));
        $years = $this->mainRepository->yearsForStudent($studentId);
        $enrollment = $years === [] ? null : $this->mainRepository->enrollment($studentId, (int) $years[0]['value']);

        return [
            'school' => $this->mainRepository->schoolProfile(),
            'student' => $this->studentData($student),
            'study_program' => $enrollment?->schoolClass?->study_program,
            'courses' => $courses,
            'totals' => $this->gradePoints($courses),
            'issued_on' => SchoolClock::today(),
        ];
    }

    /** @param array<int, array<int, float>>|null $averages nilai sekelas, bila sudah dihitung pemanggil */
    private function document(StudentEnrollment $enrollment, int $semester, ?array $averages = null): array
    {
        $class = $enrollment->schoolClass;
        $record = $this->mainRepository->reportCard($enrollment->id, $semester);
        $averages ??= $this->mainRepository->classSubjectAverages($class->id, $enrollment->academic_year_id, $semester);
        $subjects = $this->subjects($this->mainRepository->assessments($enrollment->id, $semester), $record);

        return [
            'school' => $this->mainRepository->schoolProfile(),
            'student' => $this->studentData($enrollment->student),
            'is_college' => $this->isCollege(),
            'semester' => $semester,
            'semester_label' => Semester::label($semester),
            'year_name' => $enrollment->academicYear->name,
            'class_id' => $class->id,
            'class_name' => $class->name,
            'study_program' => $class->study_program,
            'homeroom_teacher' => $class->homeroomTeacher?->name,
            'homeroom_number' => $class->homeroomTeacher?->employee_number,
            'attendance' => $this->mainRepository->attendance($enrollment->id, $enrollment->academicYear, $semester),
            'subjects' => $subjects,
            'summary' => [
                'average' => $this->mean(array_filter(array_column($subjects, 'average'), fn ($value) => $value !== null)),
                'rank' => $this->rank($averages, $enrollment->id),
                'class_size' => count($averages),
            ],
            'grade_points' => $this->isCollege() ? $this->semesterPoints($enrollment, $semester, $subjects) : null,
            'record' => [
                'spiritual_attitude' => $record?->spiritual_attitude?->value,
                'spiritual_attitude_label' => $record?->spiritual_attitude?->label(),
                'social_attitude' => $record?->social_attitude?->value,
                'social_attitude_label' => $record?->social_attitude?->label(),
                'homeroom_note' => $record?->homeroom_note,
                'extracurriculars' => $record?->extracurriculars ?? [],
                'achievements' => $record?->achievements ?? [],
                'decision' => $record?->decision?->value,
                'decision_label' => $record?->decision?->label(),
                'issued_on' => $record?->issued_on?->format('Y-m-d'),
                'published_at' => SchoolClock::display($record?->published_at, 'Y-m-d'),
            ],
            'issued_on' => $record?->issued_on?->format('Y-m-d') ?? SchoolClock::today(),
        ];
    }

    /**
     * Kelompokkan nilai per mata pelajaran. Nilai akhir adalah rata-rata
     * asesmen, masing-masing dinormalisasi terhadap nilai maksimumnya.
     *
     * @param  list<array<string, mixed>>  $assessments
     * @return list<array<string, mixed>>
     */
    private function subjects(array $assessments, ?ReportCard $record): array
    {
        $grouped = [];
        foreach ($assessments as $row) {
            $grouped[$row['subject_id']] ??= [
                'subject_id' => $row['subject_id'], 'subject' => $row['subject'], 'subject_code' => $row['subject_code'],
                'subject_group' => $row['subject_group'], 'credits' => $row['credits'],
                'passing_score' => GradeScale::passingScore($row['passing_score']), 'assessments' => [],
            ];
            $grouped[$row['subject_id']]['assessments'][] = [
                'name' => $row['assessment_name'],
                'date' => $row['assessment_date'],
                'score' => $row['score'],
                'max_score' => $row['max_score'],
                'percentage' => $row['percentage'],
                'note' => $row['note'],
            ];
        }

        foreach ($grouped as $id => $subject) {
            $average = $this->mean(array_filter(array_column($subject['assessments'], 'percentage'), fn ($value) => $value !== null));
            $predicate = $average === null ? null : GradeScale::predicate($average, $subject['passing_score']);
            $note = $record?->subject_notes[$id] ?? null;
            $grouped[$id] += [
                'average' => $average,
                'predicate' => $predicate,
                'passed' => $average !== null && $average >= $subject['passing_score'],
                'note' => $note,
                'description' => $note ?? ($predicate === null ? null : GradeScale::description($predicate, $subject['subject'])),
                ...($average === null ? ['letter' => null, 'points' => null] : GradeScale::letter($average)),
            ];
        }

        usort($grouped, fn (array $a, array $b) => [$a['subject_group'] === null, $a['subject_group'], $a['subject']]
            <=> [$b['subject_group'] === null, $b['subject_group'], $b['subject']]);

        return $grouped;
    }

    /** IP semester ini dan IPK sampai semester ini. */
    private function semesterPoints(StudentEnrollment $enrollment, int $semester, array $subjects): array
    {
        $period = $enrollment->academicYear->starts_at->format('Y-m-d').'#'.$semester;
        $history = array_filter($this->mainRepository->studyHistory($enrollment->student_id), fn (array $row) => $row['period'] <= $period);
        $current = $this->gradePoints($subjects);
        $total = $this->gradePoints($this->bestCourses($history));

        return [
            'credits' => $current['credits'], 'gpa' => $current['gpa'],
            'total_credits' => $total['credits'], 'cumulative_gpa' => $total['gpa'],
            'missing_credits' => $current['missing_credits'],
        ];
    }

    /** @return list<array<string, mixed>> satu baris per mata kuliah, nilai terbaik */
    private function bestCourses(array $history): array
    {
        $best = [];
        foreach ($history as $row) {
            if (! isset($best[$row['subject_id']]) || $row['average'] > $best[$row['subject_id']]['average']) {
                $best[$row['subject_id']] = [...$row, ...GradeScale::letter($row['average'])];
            }
        }

        return collect($best)->sortBy([['period', 'asc'], ['subject', 'asc']])->values()->all();
    }

    /** Mata kuliah tanpa SKS tidak ikut dihitung, hanya dilaporkan jumlahnya. */
    private function gradePoints(array $courses): array
    {
        $counted = array_filter($courses, fn (array $row) => $row['credits'] !== null && $row['points'] !== null);
        $credits = array_sum(array_column($counted, 'credits'));
        $points = array_sum(array_map(fn (array $row) => $row['credits'] * $row['points'], $counted));

        return [
            'credits' => $credits,
            'gpa' => $credits > 0 ? round($points / $credits, 2) : null,
            'missing_credits' => count(array_filter($courses, fn (array $row) => $row['credits'] === null)),
        ];
    }

    private function studentData($student): array
    {
        return [
            'id' => $student->id,
            'name' => $student->name,
            'student_number' => $student->student_number,
            'nisn' => $student->nisn,
            'gender_label' => $student->gender->label(),
            'birth_date' => $student->birth_date?->format('Y-m-d'),
            'status_label' => $student->status->label(),
            'address' => $student->address,
        ];
    }

    /** Rata-rata yang sama mendapat peringkat yang sama (1, 2, 2, 4). */
    private function rank(array $averages, int $enrollmentId): ?int
    {
        if (! isset($averages[$enrollmentId])) {
            return null;
        }
        $means = array_map(fn (array $subjects) => $this->mean($subjects), $averages);

        return count(array_filter($means, fn ($value) => $value > $means[$enrollmentId])) + 1;
    }

    private function mean(array $values): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), 2);
    }

    private function isCollege(): bool
    {
        return (bool) TenantContext::active()->school()?->level?->isCollege();
    }

    private function managesSchool(): bool
    {
        return (bool) TenantContext::active()->role()?->canManage();
    }

    /** @return list<array{value: int, label: string}> */
    private function accessibleClasses(User $user, int $yearId): array
    {
        if ($this->managesSchool()) {
            return $this->mainRepository->classOptions($yearId, null);
        }
        $teacher = $this->mainRepository->teacherForUser($user->id);

        return $teacher === null ? [] : $this->mainRepository->classOptions($yearId, $teacher->id);
    }

    private function authorizeClass(User $user, int $classId, int $yearId): void
    {
        abort_unless($this->hasOption($this->accessibleClasses($user, $yearId), $classId), 403);
    }

    private function authorizeEnrollment(User $user, ?StudentEnrollment $enrollment): void
    {
        if ($this->managesSchool()) {
            return;
        }
        $teacher = $this->mainRepository->teacherForUser($user->id);
        abort_unless($teacher !== null && $enrollment?->schoolClass?->homeroom_teacher_id === $teacher->id, 403);
    }

    private function hasOption(array $options, int $value): bool
    {
        return collect($options)->contains(fn (array $row) => (int) $row['value'] === $value);
    }
}

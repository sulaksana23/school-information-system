<?php

namespace App\Repositories\ReportCard;

use App\Enums\AttendanceStatus;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\Tenancy\TenantContext;
use App\Support\FinalScore;
use App\Support\SchoolClock;
use App\Support\Semester;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Itmm\EasyRepository\Implementations\Eloquent;

class ReportCardRepositoryImplement extends Eloquent implements ReportCardRepository
{
    private const ENROLLMENT_RELATIONS = [
        'student', 'schoolClass', 'schoolClass.homeroomTeacher:id,name,employee_number', 'academicYear',
    ];

    public function __construct(protected Student $model) {}

    public function student(int $studentId): ?Student
    {
        return Student::query()->find($studentId);
    }

    public function studentForUser(int $userId): ?Student
    {
        return Student::query()->where('user_id', $userId)->first();
    }

    public function teacherForUser(int $userId): ?Teacher
    {
        return Teacher::query()->where('user_id', $userId)->first();
    }

    public function yearOptions(): array
    {
        return AcademicYear::query()->orderByDesc('starts_at')->get()
            ->map(fn (AcademicYear $row) => ['value' => $row->id, 'label' => $row->name, 'active' => $row->is_active])->all();
    }

    public function yearsForStudent(int $studentId): array
    {
        return AcademicYear::query()
            ->whereHas('enrollments', fn ($query) => $query->where('student_id', $studentId))
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (AcademicYear $row) => ['value' => $row->id, 'label' => $row->name])
            ->all();
    }

    public function classOptions(int $yearId, ?int $homeroomTeacherId): array
    {
        return SchoolClass::query()
            ->whereHas('enrollments', fn ($query) => $query->where('academic_year_id', $yearId))
            ->when($homeroomTeacherId !== null, fn ($query) => $query->where('homeroom_teacher_id', $homeroomTeacherId))
            ->orderBy('grade_level')->orderBy('section')->get()
            ->map(fn (SchoolClass $row) => ['value' => $row->id, 'label' => $row->name])->all();
    }

    public function enrollment(int $studentId, int $yearId): ?StudentEnrollment
    {
        return StudentEnrollment::query()->with(self::ENROLLMENT_RELATIONS)
            ->where('student_id', $studentId)
            ->where('academic_year_id', $yearId)
            ->first();
    }

    public function enrollmentById(int $enrollmentId): ?StudentEnrollment
    {
        return StudentEnrollment::query()->with(self::ENROLLMENT_RELATIONS)->whereHas('student')->find($enrollmentId);
    }

    public function classEnrollments(int $classId, int $yearId): Collection
    {
        return StudentEnrollment::query()->with(self::ENROLLMENT_RELATIONS)
            ->whereHas('student')
            ->where('school_class_id', $classId)->where('academic_year_id', $yearId)
            ->whereIn('status', ['active', 'completed'])
            ->get()->sortBy(fn (StudentEnrollment $row) => mb_strtolower($row->student->name))->values();
    }

    public function latestGradedSemester(int $yearId, ?int $classId = null, ?int $enrollmentId = null): ?int
    {
        $semester = Grade::query()
            ->whereHas('enrollment', fn ($query) => $query->where('academic_year_id', $yearId)
                ->when($classId, fn ($inner) => $inner->where('school_class_id', $classId))
                ->when($enrollmentId, fn ($inner) => $inner->whereKey($enrollmentId)))
            ->max('semester');

        return $semester === null ? null : (int) $semester;
    }

    public function assessments(int $enrollmentId, int $semester): array
    {
        return Grade::query()
            ->with('subject')
            ->where('student_enrollment_id', $enrollmentId)
            ->where('semester', $semester)
            ->orderBy('subject_id')->orderBy('assessment_date')->orderBy('id')
            ->get()
            ->map(fn (Grade $row) => [
                'subject_id' => $row->subject_id,
                'subject' => $row->subject?->name,
                'subject_code' => $row->subject?->code,
                'subject_group' => $row->subject?->subject_group,
                'passing_score' => $row->subject?->passing_score,
                'credits' => $row->subject?->credits,
                'weights' => $row->subject?->assessmentWeights(),
                'assessment_name' => $row->assessment_name,
                'category' => $row->category->value,
                'category_label' => $row->category->label(),
                'assessment_date' => $row->assessment_date?->format('Y-m-d'),
                'score' => $row->score === null ? null : (float) $row->score,
                'max_score' => $row->max_score === null ? null : (float) $row->max_score,
                'percentage' => $row->score === null || (float) $row->max_score <= 0
                    ? null
                    : round((float) $row->score * 100 / (float) $row->max_score, 2),
                'note' => $row->note,
            ])->all();
    }

    public function attendance(int $enrollmentId, AcademicYear $year, int $semester): array
    {
        $boundary = Semester::secondStartsAt($year);
        $rows = Attendance::query()
            ->where('student_enrollment_id', $enrollmentId)
            ->whereDate('attendance_date', $semester === 2 ? '>=' : '<', $boundary)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = ['present' => 0, 'sick' => 0, 'excused' => 0, 'absent' => 0, 'total' => 0];
        foreach (AttendanceStatus::cases() as $status) {
            $summary[$status->value] = (int) ($rows[$status->value] ?? 0);
            $summary['total'] += $summary[$status->value];
        }

        return $summary;
    }

    public function classSubjectAverages(int $classId, int $yearId, int $semester): array
    {
        // Satu kueri agregat untuk seluruh kelas supaya peringkat tidak
        // memicu kueri per siswa.
        $rows = Grade::query()
            ->whereHas('enrollment', fn ($query) => $query->whereHas('student')->where('school_class_id', $classId)
                ->where('academic_year_id', $yearId)->whereIn('status', ['active', 'completed']))
            ->where('semester', $semester)
            ->selectRaw('student_enrollment_id, subject_id, category, sum((score * 100.0) / max_score) as total, count(score) as scored')
            ->groupBy('student_enrollment_id', 'subject_id', 'category')->toBase()->get();
        $weights = $this->subjectWeights();

        $groups = [];
        foreach ($rows as $row) {
            $groups[(int) $row->student_enrollment_id][(int) $row->subject_id][$row->category] = ['total' => (float) $row->total, 'count' => (int) $row->scored];
        }

        $averages = [];
        foreach ($groups as $enrollmentId => $subjects) {
            foreach ($subjects as $subjectId => $group) {
                $score = FinalScore::calculate($group, $weights[$subjectId] ?? null);
                if ($score !== null) {
                    $averages[$enrollmentId][$subjectId] = $score;
                }
            }
        }

        return $averages;
    }

    public function studyHistory(int $studentId): array
    {
        $weights = $this->subjectWeights();

        return Grade::query()
            ->join('student_enrollments', 'student_enrollments.id', '=', 'grades.student_enrollment_id')
            ->join('academic_years', 'academic_years.id', '=', 'student_enrollments.academic_year_id')
            ->join('subjects', 'subjects.id', '=', 'grades.subject_id')
            ->where('student_enrollments.student_id', $studentId)
            ->groupBy('academic_years.id', 'academic_years.name', 'academic_years.starts_at', 'grades.semester',
                'subjects.id', 'subjects.code', 'subjects.name', 'subjects.credits', 'grades.category')
            ->orderBy('academic_years.starts_at')->orderBy('grades.semester')->orderBy('subjects.name')
            ->selectRaw('academic_years.name as year_name, academic_years.starts_at as year_starts_at, grades.semester,
                subjects.id as subject_id, subjects.code as subject_code, subjects.name as subject, subjects.credits,
                grades.category, sum((grades.score * 100.0) / grades.max_score) as total, count(grades.score) as scored')
            ->toBase()->get()
            ->groupBy(fn ($row) => $row->year_starts_at.'#'.$row->semester.'#'.$row->subject_id)
            ->map(function (Collection $categories) use ($weights) {
                $row = $categories->first();
                $row->average_score = FinalScore::calculate($categories->mapWithKeys(fn ($item) => [
                    $item->category => ['total' => (float) $item->total, 'count' => (int) $item->scored],
                ])->all(), $weights[(int) $row->subject_id] ?? null);

                return $row;
            })
            ->filter(fn ($row) => $row->average_score !== null)->values()
            ->map(fn ($row) => [
                'year_name' => $row->year_name,
                'period' => substr((string) $row->year_starts_at, 0, 10).'#'.$row->semester,
                'semester' => (int) $row->semester,
                'subject_id' => (int) $row->subject_id,
                'subject_code' => $row->subject_code,
                'subject' => $row->subject,
                'credits' => $row->credits === null ? null : (int) $row->credits,
                'average' => round((float) $row->average_score, 2),
            ])->all();
    }

    public function reportCard(int $enrollmentId, int $semester): ?ReportCard
    {
        return ReportCard::query()->where('student_enrollment_id', $enrollmentId)->where('semester', $semester)->first();
    }

    public function reportCards(array $enrollmentIds, int $semester): Collection
    {
        return ReportCard::query()->whereIn('student_enrollment_id', $enrollmentIds)
            ->where('semester', $semester)->get()->keyBy('student_enrollment_id');
    }

    public function publishedFor(int $studentId): array
    {
        return ReportCard::query()->with('enrollment.academicYear')
            ->whereHas('enrollment', fn ($query) => $query->where('student_id', $studentId))
            ->whereNotNull('published_at')->get()
            ->sortByDesc(fn (ReportCard $row) => $row->enrollment->academicYear->starts_at->format('Y-m-d').$row->semester)
            ->map(fn (ReportCard $row) => [
                'academic_year_id' => $row->enrollment->academic_year_id,
                'semester' => $row->semester,
                'year_name' => $row->enrollment->academicYear->name,
                'published_at' => SchoolClock::display($row->published_at, 'Y-m-d'),
            ])->values()->all();
    }

    public function save(int $enrollmentId, int $semester, array $data, int $userId): ReportCard
    {
        return DB::transaction(function () use ($enrollmentId, $semester, $data, $userId) {
            $record = ReportCard::query()->firstOrNew(['student_enrollment_id' => $enrollmentId, 'semester' => $semester]);
            $this->persist($record, [...$data, 'updated_by' => $userId], $userId);

            return $record;
        });
    }

    public function setPublished(array $enrollmentIds, int $semester, bool $published, int $userId): array
    {
        return DB::transaction(function () use ($enrollmentIds, $semester, $published, $userId) {
            $existing = $this->reportCards($enrollmentIds, $semester);
            $changed = [];
            foreach ($enrollmentIds as $enrollmentId) {
                $record = $existing->get($enrollmentId)
                    ?? new ReportCard(['student_enrollment_id' => $enrollmentId, 'semester' => $semester]);
                if (($record->published_at !== null) === $published) {
                    continue;
                }
                $this->persist($record, [
                    'published_at' => $published ? now() : null,
                    'published_document' => null,
                    'issued_on' => $record->issued_on ?? ($published ? SchoolClock::today() : null),
                    'updated_by' => $userId,
                ], $userId);
                $changed[] = $enrollmentId;
            }

            return $changed;
        });
    }

    public function storePublishedDocument(int $enrollmentId, int $semester, array $document): void
    {
        ReportCard::query()->where('student_enrollment_id', $enrollmentId)->where('semester', $semester)
            ->sole()->update(['published_document' => $document]);
    }

    public function schoolProfile(): array
    {
        $schoolId = TenantContext::active()->schoolId();
        $school = $schoolId === null ? null : School::query()->find($schoolId);

        return [
            'name' => $school?->name,
            'logo_url' => $school?->logoUrl(),
            'npsn' => $school?->npsn,
            'level' => $school?->level?->value,
            'address' => $school?->address,
            'city' => $school?->city,
            'phone' => $school?->phone,
            'email' => $school?->email,
            'website' => $school?->website,
            'headmaster_name' => $school?->headmaster_name,
            'headmaster_number' => $school?->headmaster_number,
        ];
    }

    /** @return array<int, array<string, int>|null> */
    private function subjectWeights(): array
    {
        return Subject::query()->get()->mapWithKeys(fn (Subject $row) => [$row->id => $row->assessmentWeights()])->all();
    }

    private function persist(ReportCard $record, array $data, int $userId): void
    {
        $old = $record->exists ? $this->snapshot($record) : null;
        $record->fill($data)->save();
        $new = $this->snapshot($record);
        if ($old === $new) {
            return;
        }
        AuditLog::query()->create([
            'user_id' => $userId, 'event' => $old === null ? 'created' : 'updated', 'auditable_type' => 'report-card',
            'auditable_id' => $record->id, 'old_values' => $old, 'new_values' => $new,
        ]);
    }

    /** Semua isian dirangkum menjadi teks supaya terbaca di halaman Riwayat Perubahan. */
    private function snapshot(ReportCard $record): array
    {
        return [
            'spiritual_attitude' => $record->spiritual_attitude?->label(),
            'social_attitude' => $record->social_attitude?->label(),
            'homeroom_note' => $record->homeroom_note,
            'extracurriculars' => collect($record->extracurriculars)
                ->map(fn (array $row) => trim($row['name'].' '.($row['grade'] ?? '').' '.($row['note'] ?? '')))->implode(', ') ?: null,
            'achievements' => collect($record->achievements)->implode(', ') ?: null,
            'subject_notes' => collect($record->subject_notes)->implode(' | ') ?: null,
            'decision' => $record->decision?->label(),
            'issued_on' => $record->issued_on?->format('Y-m-d'),
            'published' => $record->published_at === null ? 'Belum' : 'Sudah',
        ];
    }
}

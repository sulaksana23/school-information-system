<?php

namespace App\Repositories\Promotion;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Repositories\Concerns\RecordsAudit;
use App\Support\SchoolClock;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Implementations\Eloquent;

class PromotionRepositoryImplement extends Eloquent implements PromotionRepository
{
    use RecordsAudit;

    public function __construct(protected StudentEnrollment $model) {}

    public function years(): Collection
    {
        return AcademicYear::query()->orderByDesc('starts_at')->get();
    }

    public function classes(): Collection
    {
        return SchoolClass::query()->orderBy('grade_level')->orderBy('section')->get();
    }

    public function activeEnrollments(int $classId, int $yearId): Collection
    {
        return StudentEnrollment::query()
            ->with(['student', 'schoolClass', 'academicYear', 'reportCards' => fn ($query) => $query->where('semester', 2)])
            ->whereHas('student', fn ($query) => $query->where('status', StudentStatus::ACTIVE))
            ->where('school_class_id', $classId)->where('academic_year_id', $yearId)->where('status', EnrollmentStatus::ACTIVE)
            ->get()->sortBy(fn (StudentEnrollment $row) => mb_strtolower($row->student->name))->values();
    }

    public function placedStudentIds(array $studentIds, int $yearId): array
    {
        return StudentEnrollment::query()->where('academic_year_id', $yearId)->whereIn('student_id', $studentIds)
            ->pluck('student_id')->map(fn ($id) => (int) $id)->all();
    }

    public function move(StudentEnrollment $enrollment, int $classId, AcademicYear $year): void
    {
        $this->complete($enrollment);
        $next = StudentEnrollment::query()->create([
            'student_id' => $enrollment->student_id, 'school_class_id' => $classId, 'academic_year_id' => $year->id,
            'enrolled_at' => $year->starts_at, 'status' => EnrollmentStatus::ACTIVE,
        ]);
        $this->audit('enrollments', $next->id, null, $this->snapshot($next));
    }

    public function graduate(StudentEnrollment $enrollment): void
    {
        $this->complete($enrollment);
        $old = ['status' => $enrollment->student->status->value];
        $enrollment->student->update(['status' => StudentStatus::GRADUATED]);
        $this->audit('students', $enrollment->student_id, $old, ['status' => StudentStatus::GRADUATED->value]);
    }

    /**
     * Penempatan hanya ditutup bila tahun ajarannya sudah berakhir. Selama masih
     * berjalan, siswa tetap ada di daftar absensi dan nilai kelas lamanya.
     */
    private function complete(StudentEnrollment $enrollment): void
    {
        if ($enrollment->academicYear->ends_at->toDateString() >= SchoolClock::today()) {
            return;
        }
        $old = $this->snapshot($enrollment);
        $enrollment->update(['status' => EnrollmentStatus::COMPLETED]);
        $this->audit('enrollments', $enrollment->id, $old, $this->snapshot($enrollment));
    }

    private function snapshot(StudentEnrollment $row): array
    {
        return ['class' => $row->schoolClass->name, 'year' => $row->academicYear->name, 'status' => $row->status->label()];
    }
}

<?php

namespace App\Repositories\CourseSelection;

use App\Enums\CourseSelectionStatus;
use App\Models\AcademicYear;
use App\Models\CourseSelection;
use App\Models\Grade;
use App\Models\LessonSchedule;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Models\TeacherAssignment;
use App\Repositories\Concerns\RecordsAudit;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Implementations\Eloquent;

class CourseSelectionRepositoryImplement extends Eloquent implements CourseSelectionRepository
{
    use RecordsAudit;

    private const ENROLLMENT_RELATIONS = ['student', 'schoolClass.homeroomTeacher', 'academicYear'];

    public function __construct(protected CourseSelection $model) {}

    public function openSemester(): ?int
    {
        $semester = School::query()->whereKey(TenantContext::active()->requireSchoolId())->value('course_selection_semester');

        return $semester === null ? null : (int) $semester;
    }

    public function setOpenSemester(?int $semester): void
    {
        School::query()->whereKey(TenantContext::active()->requireSchoolId())->update(['course_selection_semester' => $semester]);
    }

    public function activeYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_active', true)->first();
    }

    public function activeEnrollmentForUser(int $userId): ?StudentEnrollment
    {
        return StudentEnrollment::query()->with(self::ENROLLMENT_RELATIONS)
            ->whereHas('student', fn ($query) => $query->where('user_id', $userId))
            ->whereHas('academicYear', fn ($query) => $query->where('is_active', true))
            ->where('status', 'active')->first();
    }

    public function enrollment(int $enrollmentId): ?StudentEnrollment
    {
        return StudentEnrollment::query()->with(self::ENROLLMENT_RELATIONS)->whereHas('student')->find($enrollmentId);
    }

    public function enrollments(int $yearId, ?int $classId, ?int $homeroomTeacherId): Collection
    {
        return StudentEnrollment::query()->with(self::ENROLLMENT_RELATIONS)->whereHas('student')
            ->where('academic_year_id', $yearId)->where('status', 'active')
            ->when($classId, fn ($query) => $query->where('school_class_id', $classId))
            ->when($homeroomTeacherId, fn ($query) => $query->whereHas('schoolClass', fn ($inner) => $inner->where('homeroom_teacher_id', $homeroomTeacherId)))
            ->get()->sortBy(fn (StudentEnrollment $row) => mb_strtolower($row->student->name))->values();
    }

    public function classOptions(?int $homeroomTeacherId): array
    {
        return SchoolClass::query()->when($homeroomTeacherId, fn ($query) => $query->where('homeroom_teacher_id', $homeroomTeacherId))
            ->orderBy('grade_level')->orderBy('section')->get()
            ->map(fn (SchoolClass $row) => ['value' => $row->id, 'label' => $row->name])->all();
    }

    public function offerings(int $yearId): array
    {
        $schedules = LessonSchedule::query()->where('academic_year_id', $yearId)->orderBy('day_of_week')->orderBy('starts_at')->get()
            ->groupBy(fn (LessonSchedule $row) => $row->school_class_id.'-'.$row->subject_id);

        return TeacherAssignment::query()->with(['subject', 'schoolClass', 'teacher'])->where('academic_year_id', $yearId)->get()
            ->groupBy(fn (TeacherAssignment $row) => $row->school_class_id.'-'.$row->subject_id)
            ->map(fn (Collection $rows, string $key) => [
                'key' => $key,
                'school_class_id' => $rows->first()->school_class_id, 'class_name' => $rows->first()->schoolClass->name,
                'study_program' => $rows->first()->schoolClass->study_program,
                'subject_id' => $rows->first()->subject_id, 'code' => $rows->first()->subject->code,
                'subject' => $rows->first()->subject->name, 'credits' => $rows->first()->subject->credits,
                'teachers' => $rows->map(fn (TeacherAssignment $row) => $row->teacher?->name)->filter()->unique()->implode(', '),
                'schedule' => $schedules->get($key, collect())->map(fn (LessonSchedule $row) => [
                    'day_of_week' => $row->day_of_week, 'day_label' => LessonSchedule::dayLabel($row->day_of_week),
                    'starts_at' => substr((string) $row->starts_at, 0, 5), 'ends_at' => substr((string) $row->ends_at, 0, 5),
                    'room' => $row->room,
                ])->values()->all(),
            ])->sortBy([['subject', 'asc'], ['class_name', 'asc']])->values()->all();
    }

    public function selection(int $enrollmentId, int $semester): ?CourseSelection
    {
        return CourseSelection::query()->with(['items.subject', 'items.schoolClass'])
            ->where('student_enrollment_id', $enrollmentId)->where('semester', $semester)->first();
    }

    public function selections(array $enrollmentIds, int $semester): Collection
    {
        return CourseSelection::query()->with('items.subject')->whereIn('student_enrollment_id', $enrollmentIds)
            ->where('semester', $semester)->get()->keyBy('student_enrollment_id');
    }

    public function save(int $enrollmentId, int $semester, array $items, CourseSelectionStatus $status): CourseSelection
    {
        $selection = CourseSelection::query()->firstOrNew(['student_enrollment_id' => $enrollmentId, 'semester' => $semester]);
        $old = $selection->exists ? $this->snapshot($selection) : null;
        $selection->fill(['status' => $status, 'submitted_at' => $status === CourseSelectionStatus::SUBMITTED ? now() : null])->save();
        $selection->items()->delete();
        foreach ($items as $item) {
            $selection->items()->create(['school_class_id' => $item['school_class_id'], 'subject_id' => $item['subject_id']]);
        }
        $this->audit('course-selections', $selection->id, $old, $this->snapshot($selection));

        return $selection;
    }

    public function review(CourseSelection $selection, CourseSelectionStatus $status, ?string $note, int $userId): void
    {
        $old = $this->snapshot($selection);
        $selection->update(['status' => $status, 'note' => $note, 'reviewed_by' => $userId, 'reviewed_at' => now()]);
        $this->audit('course-selections', $selection->id, $old, $this->snapshot($selection));
    }

    public function hasGrades(CourseSelection $selection): bool
    {
        return Grade::query()->where('student_enrollment_id', $selection->student_enrollment_id)
            ->where('semester', $selection->semester)->exists();
    }

    private function snapshot(CourseSelection $selection): array
    {
        return [
            'status' => $selection->status->label(), 'note' => $selection->note,
            'courses' => $selection->items()->with(['subject', 'schoolClass'])->get()
                ->map(fn ($item) => "{$item->subject->code} ({$item->schoolClass->name})")->sort()->implode(', ') ?: null,
        ];
    }
}

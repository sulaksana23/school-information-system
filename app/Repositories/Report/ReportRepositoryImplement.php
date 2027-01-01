<?php

namespace App\Repositories\Report;

use App\Enums\AttendanceStatus;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Support\FinalScore;
use Itmm\EasyRepository\Implementations\Eloquent;

class ReportRepositoryImplement extends Eloquent implements ReportRepository
{
    public function __construct(protected StudentEnrollment $model) {}

    public function catalogRecords(string $section): array
    {
        return match ($section) {
            'classes' => SchoolClass::query()->with('homeroomTeacher')->orderBy('grade_level')->orderBy('section')->get()
                ->map(fn (SchoolClass $row) => [
                    'id' => $row->id, 'name' => $row->name, 'grade_level' => $row->grade_level, 'section' => $row->section,
                    'homeroom_teacher_id' => $row->homeroom_teacher_id, 'homeroom_teacher_name' => $row->homeroomTeacher?->name,
                ])->values()->all(),
            'academic-years' => AcademicYear::query()->orderByDesc('starts_at')->get()
                ->map(fn (AcademicYear $row) => [
                    'id' => $row->id, 'name' => $row->name, 'starts_at' => $row->starts_at->format('Y-m-d'),
                    'ends_at' => $row->ends_at->format('Y-m-d'), 'is_active' => $row->is_active,
                    'status_label' => $row->is_active ? 'Aktif' : 'Arsip',
                ])->values()->all(),
            default => [],
        };
    }

    public function reportData(int $yearId, ?int $classId = null): array
    {
        // Hitungan absensi diambil sebagai subselect agregat (withCount), bukan kueri per baris
        // enrollment. Subselect tetap melewati relasi Eloquent sehingga global
        // scope tenant ikut terpasang.
        $finals = $this->averages($yearId, $classId);
        $rows = StudentEnrollment::query()
            ->with(['student:id,student_number,name', 'schoolClass:id,name'])
            ->withCount('attendances as attendance_count')
            ->withCount(['attendances as present_count' => fn ($query) => $query->where('status', AttendanceStatus::PRESENT->value)])
            ->withCount(['attendances as absent_count' => fn ($query) => $query->whereIn('status', [
                AttendanceStatus::SICK->value, AttendanceStatus::EXCUSED->value, AttendanceStatus::ABSENT->value,
            ])])
            ->where('academic_year_id', $yearId)
            ->where('status', 'active')->when($classId, fn ($q) => $q->where('school_class_id', $classId))
            ->orderBy('school_class_id')->orderBy('id')->get()->map(fn (StudentEnrollment $row) => [
                'student_id' => $row->student_id,
                'student_number' => $row->student->student_number, 'student_name' => $row->student->name,
                'class_name' => $row->schoolClass->name, 'attendance_count' => (int) $row->attendance_count,
                'present_count' => (int) $row->present_count,
                'absent_count' => (int) $row->absent_count,
                'average_score' => $finals[$row->id] ?? null,
            ])->all();
        $averages = array_values(array_filter(array_column($rows, 'average_score'), fn ($value) => $value !== null));

        return [
            'students' => count($rows), 'attendance_records' => array_sum(array_column($rows, 'attendance_count')),
            'present_records' => array_sum(array_column($rows, 'present_count')),
            'absent_records' => array_sum(array_column($rows, 'absent_count')),
            'average_score' => count($averages) ? round(array_sum(array_map('floatval', $averages)) / count($averages), 2) : null,
            'rows' => $rows,
        ];
    }

    /** @return array<int, float> rata-rata nilai akhir mapel (berbobot) per penempatan */
    private function averages(int $yearId, ?int $classId): array
    {
        $weights = Subject::query()->get()->mapWithKeys(fn (Subject $row) => [$row->id => $row->assessmentWeights()])->all();
        $finals = [];
        Grade::query()
            ->whereHas('enrollment', fn ($query) => $query->where('academic_year_id', $yearId)->where('status', 'active')
                ->when($classId, fn ($inner) => $inner->where('school_class_id', $classId)))
            ->whereNotNull('score')->where('max_score', '>', 0)
            ->selectRaw('student_enrollment_id, subject_id, semester, category, sum((score * 100.0) / max_score) as total, count(score) as scored')
            ->groupBy('student_enrollment_id', 'subject_id', 'semester', 'category')->toBase()->get()
            ->groupBy(fn ($row) => $row->student_enrollment_id.'#'.$row->semester.'#'.$row->subject_id)
            ->each(function ($rows) use ($weights, &$finals) {
                $first = $rows->first();
                $score = FinalScore::calculate($rows->mapWithKeys(fn ($row) => [
                    $row->category => ['total' => (float) $row->total, 'count' => (int) $row->scored],
                ])->all(), $weights[(int) $first->subject_id] ?? null);
                if ($score !== null) {
                    $finals[(int) $first->student_enrollment_id][] = $score;
                }
            });

        return array_map(fn (array $scores) => round(array_sum($scores) / count($scores), 2), $finals);
    }
}

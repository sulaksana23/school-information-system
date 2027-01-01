<?php

namespace App\Services\Promotion;

use App\Enums\ReportDecision;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Repositories\Promotion\PromotionRepository;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

/** Kenaikan kelas dan kelulusan satu kelas sekaligus, dengan usulan dari keputusan rapor semester 2. */
class PromotionServiceImplement extends Service
{
    public function __construct(protected PromotionRepository $mainRepository) {}

    public function page(array $filters): array
    {
        $years = $this->mainRepository->years();
        $classes = $this->mainRepository->classes();
        $year = isset($filters['academic_year_id'])
            ? $years->firstWhere('id', (int) $filters['academic_year_id']) ?? abort(404)
            : $years->firstWhere('is_active', true) ?? $years->first();
        $class = isset($filters['school_class_id'])
            ? $classes->firstWhere('id', (int) $filters['school_class_id']) ?? abort(404)
            : $classes->first();
        $laterYears = $year === null ? collect() : $years->filter(fn (AcademicYear $row) => $row->starts_at->gt($year->starts_at))->sortBy('starts_at')->values();
        $target = isset($filters['target_year_id'])
            ? $laterYears->firstWhere('id', (int) $filters['target_year_id']) ?? abort(404)
            : $laterYears->first();

        $enrollments = $year === null || $class === null ? collect() : $this->mainRepository->activeEnrollments($class->id, $year->id);
        $placed = $target === null ? [] : $this->mainRepository->placedStudentIds($enrollments->pluck('student_id')->all(), $target->id);
        $next = $class === null ? null : $this->nextClass($class, $classes->all());

        return [
            'years' => $years->map(fn (AcademicYear $row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'target_years' => $laterYears->map(fn (AcademicYear $row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'classes' => $classes->map(fn (SchoolClass $row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'selected_year' => $year?->id, 'selected_class' => $class?->id, 'selected_target' => $target?->id,
            'next_class' => $next?->id,
            'is_last_grade' => $class !== null && $class->grade_level >= $this->lastGrade(),
            'students' => $enrollments->map(function (StudentEnrollment $row) use ($next, $class, $placed) {
                $decision = $row->reportCards->first()?->decision;

                return [
                    'enrollment_id' => $row->id, 'student_number' => $row->student->student_number, 'name' => $row->student->name,
                    'decision_label' => $decision?->label(),
                    'already_placed' => in_array($row->student_id, $placed, true),
                    'action' => match ($decision) {
                        ReportDecision::PROMOTED => $next === null ? '' : 'move',
                        ReportDecision::RETAINED => 'move',
                        ReportDecision::GRADUATED => 'graduate',
                        default => '',
                    },
                    'school_class_id' => match ($decision) {
                        ReportDecision::PROMOTED => $next?->id,
                        ReportDecision::RETAINED => $class->id,
                        default => null,
                    },
                ];
            })->all(),
        ];
    }

    /** @return array{moved: int, graduated: int} */
    public function process(array $data): array
    {
        $years = $this->mainRepository->years();
        $year = $years->firstWhere('id', (int) $data['academic_year_id']) ?? abort(404);
        $target = isset($data['target_year_id']) ? $years->firstWhere('id', (int) $data['target_year_id']) ?? abort(404) : null;
        $classIds = $this->mainRepository->classes()->pluck('id')->all();

        return DB::transaction(function () use ($data, $year, $target, $classIds) {
            $enrollments = $this->mainRepository->activeEnrollments((int) $data['school_class_id'], $year->id)->keyBy('id');
            $placed = $target === null ? [] : $this->mainRepository->placedStudentIds($enrollments->pluck('student_id')->all(), $target->id);
            $result = ['moved' => 0, 'graduated' => 0];

            foreach ($data['students'] as $row) {
                $enrollment = $enrollments->get((int) $row['enrollment_id']);
                if ($enrollment === null) {
                    throw ValidationException::withMessages(['students' => 'Daftar siswa berubah. Muat ulang halaman lalu coba lagi.']);
                }
                if ($row['action'] === 'graduate') {
                    $this->mainRepository->graduate($enrollment);
                    $result['graduated']++;

                    continue;
                }
                if ($target === null || ! $target->starts_at->gt($year->starts_at)) {
                    throw ValidationException::withMessages(['target_year_id' => 'Pilih tahun ajaran tujuan yang dimulai setelah tahun ajaran asal.']);
                }
                if (! in_array((int) ($row['school_class_id'] ?? 0), $classIds, true)) {
                    throw ValidationException::withMessages(['students' => "Pilih kelas tujuan untuk {$enrollment->student->name}."]);
                }
                if (in_array($enrollment->student_id, $placed, true)) {
                    throw ValidationException::withMessages(['students' => "{$enrollment->student->name} sudah ditempatkan pada tahun ajaran {$target->name}."]);
                }
                $this->mainRepository->move($enrollment, (int) $row['school_class_id'], $target);
                $result['moved']++;
            }

            return $result;
        });
    }

    /** Kelas satu tingkat di atas: rombel yang sama, lalu jurusan yang sama, lalu satu-satunya pilihan. */
    private function nextClass(SchoolClass $class, array $classes): ?SchoolClass
    {
        $candidates = collect($classes)->where('grade_level', $class->grade_level + 1);

        return $candidates->firstWhere('section', $class->section)
            ?? ($class->study_program === null ? null : $candidates->firstWhere('study_program', $class->study_program))
            ?? ($candidates->count() === 1 ? $candidates->first() : null);
    }

    private function lastGrade(): int
    {
        return (TenantContext::active()->school()?->level?->gradeRange() ?? [1, 12])[1];
    }
}

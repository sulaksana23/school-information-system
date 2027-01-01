<?php

namespace App\Services\Grade;

use App\Enums\AssessmentCategory;
use App\Enums\SchoolRole;
use App\Models\School;
use App\Models\User;
use App\Repositories\Grade\GradeRepository;
use App\Services\Tenancy\TenantContext;
use App\Support\SchoolClock;
use App\Support\Semester;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

class GradeServiceImplement extends Service
{
    public function __construct(protected GradeRepository $mainRepository) {}

    public function gradePage(User $user, array $filters): array
    {
        $years = $this->yearOptions();
        $yearId = (int) ($filters['academic_year_id'] ?? $this->activeYearId($years));
        $classes = $this->mainRepository->availableClasses($user, $yearId ?: null);
        $classId = (int) ($filters['school_class_id'] ?? ($classes[0]['value'] ?? 0));
        if ($classId && ! collect($classes)->contains(fn ($row) => (int) $row['value'] === $classId)) {
            abort(403);
        }
        $subjects = $classId && $yearId ? $this->mainRepository->availableSubjects($user, $classId, $yearId) : [];
        $subjectId = (int) ($filters['subject_id'] ?? ($subjects[0]['value'] ?? 0));
        if ($subjectId && ! collect($subjects)->contains(fn ($row) => (int) $row['value'] === $subjectId)) {
            abort(403);
        }
        $assessment = trim((string) ($filters['assessment_name'] ?? 'Penilaian 1')) ?: 'Penilaian 1';
        $assessments = $classId && $yearId && $subjectId ? $this->mainRepository->assessments($classId, $yearId, $subjectId) : [];
        $semester = $yearId
            ? $this->resolveSemester($filters, $assessments, $assessment, $yearId, $filters['assessment_date'] ?? SchoolClock::today())
            : 1;
        $roster = $classId && $yearId && $subjectId ? $this->mainRepository->gradeRoster($classId, $yearId, $subjectId, $semester, $assessment) : [];
        // Asesmen yang sudah ada membawa tanggal dan skalanya sendiri. Tanpa ini,
        // membuka lalu menyimpan ulang akan menimpanya dengan hari ini dan 100.
        $stored = $this->storedAssessment($assessments, $assessment, $semester);
        $maxScore = $filters['max_score'] ?? $stored['max_score'] ?? 100;
        $assessmentDate = $filters['assessment_date'] ?? $stored['date'] ?? SchoolClock::today();

        return [
            'years' => $years, 'classes' => $classes, 'subjects' => $subjects,
            'selected_year' => $yearId ?: null, 'selected_class' => $classId ?: null, 'selected_subject' => $subjectId ?: null,
            'assessment_name' => $assessment, 'assessment_date' => $assessmentDate,
            'semester' => $semester, 'semesters' => Semester::options(),
            'category' => $stored['category'] ?? AssessmentCategory::guess($assessment)->value, 'categories' => AssessmentCategory::options(),
            'max_score' => $maxScore, 'students' => $roster, 'assessments' => $assessments,
            'grade_lock' => [
                'days' => $this->lockAfterDays(),
                'locked' => ! $this->canOverrideLock()
                    && ($this->isLocked($assessmentDate) || $this->isLocked($stored['date'] ?? null)),
            ],
        ];
    }

    public function saveGrades(User $user, array $data): void
    {
        $assessment = $this->resolveAssessment($user, $data);
        if ($assessment['locked']) {
            $days = $this->lockAfterDays();
            throw ValidationException::withMessages([
                'students' => "Nilai untuk asesmen ini sudah dikunci ({$days} hari setelah tanggal asesmen). Ajukan koreksi supaya administrator sekolah bisa menyetujuinya.",
            ]);
        }
        $data = $assessment['data'];
        $classId = (int) $data['school_class_id'];
        $yearId = (int) $data['academic_year_id'];
        $subjectId = (int) $data['subject_id'];

        foreach ($data['students'] as $row) {
            if (isset($row['score']) && $row['score'] !== '' && (float) $row['score'] > (float) $data['max_score']) {
                throw ValidationException::withMessages(['students' => 'Nilai siswa tidak boleh melebihi nilai maksimum.']);
            }
        }
        $expected = collect($this->mainRepository->gradeRoster($classId, $yearId, $subjectId, $data['semester'], $data['assessment_name']))->pluck('enrollment_id')->map(fn ($id) => (int) $id)->sort()->values();
        $provided = collect($data['students'])->pluck('enrollment_id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($expected->all() !== $provided->all()) {
            throw ValidationException::withMessages(['students' => 'Daftar siswa berubah. Muat ulang halaman sebelum menyimpan nilai.']);
        }
        if (! $this->mainRepository->classYearSubjectShareTenant($classId, $yearId, $subjectId)) {
            throw ValidationException::withMessages(['subject_id' => 'Kelas, tahun ajaran, dan mata pelajaran bukan milik sekolah yang sama.']);
        }
        $this->mainRepository->saveGrades($data, $user->id);
    }

    /**
     * Melengkapi semester, tanggal, dan jenis asesmen yang dikirim, lalu memeriksa kuncinya.
     *
     * @return array{data: array, stored: ?array, locked: bool}
     */
    public function resolveAssessment(User $user, array $data): array
    {
        $classId = (int) $data['school_class_id'];
        $yearId = (int) $data['academic_year_id'];
        $subjectId = (int) $data['subject_id'];
        abort_unless($this->mainRepository->teacherCanAccess($user, $classId, $yearId, $subjectId), 403);

        // Kebijakan kunci nilai sekolah: setelah batas hari terlewati, guru hanya
        // dapat mengajukan koreksi. Admin/tata usaha tetap dapat mengubah nilai,
        // dan setiap penyimpanan tercatat di audit log.
        // Tanggal yang tersimpan ikut diperiksa; kalau tidak, kunci bisa
        // dilewati dengan mengirim tanggal asesmen yang lebih baru.
        $data['assessment_date'] ??= SchoolClock::today();
        $assessments = $this->mainRepository->assessments($classId, $yearId, $subjectId);
        $data['semester'] = $this->resolveSemester($data, $assessments, $data['assessment_name'], $yearId, $data['assessment_date']);
        $stored = $this->storedAssessment($assessments, $data['assessment_name'], $data['semester']);
        $data['category'] ??= $stored['category'] ?? AssessmentCategory::guess($data['assessment_name'])->value;

        return [
            'data' => $data, 'stored' => $stored,
            'locked' => ! $this->canOverrideLock()
                && ($this->isLocked($data['assessment_date']) || $this->isLocked($stored['date'] ?? null)),
        ];
    }

    /** Asesmen yang tersimpan sekarang, tanpa pemeriksaan akses. */
    public function findAssessment(array $data): ?array
    {
        return $this->storedAssessment(
            $this->mainRepository->assessments((int) $data['school_class_id'], (int) $data['academic_year_id'], (int) $data['subject_id']),
            $data['assessment_name'], (int) $data['semester'],
        );
    }

    private function yearOptions(): array
    {
        return collect($this->mainRepository->catalogRecords('academic-years'))->map(fn ($row) => [
            'value' => $row['id'], 'label' => $row['name'], 'active' => $row['is_active'],
        ])->all();
    }

    /** Batas koreksi nilai (hari) untuk sekolah aktif; null = tanpa kunci. */
    private function lockAfterDays(): ?int
    {
        $schoolId = TenantContext::active()->schoolId();

        return $schoolId === null
            ? null
            : School::query()->whereKey($schoolId)->value('grade_lock_after_days');
    }

    /** @param list<array{name: string, semester: int, category: string, date: ?string, max_score: float}> $assessments */
    private function storedAssessment(array $assessments, string $name, ?int $semester = null): ?array
    {
        return collect($assessments)->first(fn (array $row) => mb_strtolower($row['name']) === mb_strtolower($name)
            && ($semester === null || $row['semester'] === $semester));
    }

    /** Semester yang dipilih; tanpa pilihan, ikut asesmen bernama sama yang tersimpan, lalu tanggalnya. */
    private function resolveSemester(array $input, array $assessments, string $name, int $yearId, string $date): int
    {
        return (int) ($input['semester']
            ?? $this->storedAssessment($assessments, $name)['semester']
            ?? $this->mainRepository->semesterForDate($yearId, $date));
    }

    private function isLocked(?string $assessmentDate): bool
    {
        $days = $this->lockAfterDays();
        if ($days === null || $assessmentDate === null) {
            return false;
        }

        return SchoolClock::today() > Carbon::parse($assessmentDate)->addDays($days)->toDateString();
    }

    private function canOverrideLock(): bool
    {
        return in_array(TenantContext::active()->role(), [SchoolRole::ADMIN, SchoolRole::STAFF], true);
    }

    private function activeYearId(array $years): ?int
    {
        foreach ($years as $year) {
            if ($year['active']) {
                return (int) $year['value'];
            }
        }

        return isset($years[0]) ? (int) $years[0]['value'] : null;
    }
}

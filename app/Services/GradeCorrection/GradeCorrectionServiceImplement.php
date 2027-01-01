<?php

namespace App\Services\GradeCorrection;

use App\Enums\GradeCorrectionStatus;
use App\Enums\SchoolRole;
use App\Models\GradeCorrection;
use App\Models\User;
use App\Repositories\Grade\GradeRepository;
use App\Repositories\GradeCorrection\GradeCorrectionRepository;
use App\Services\Grade\GradeServiceImplement;
use App\Services\Tenancy\TenantContext;
use App\Support\SchoolClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

/** Koreksi nilai terkunci: guru mengajukan, pengelola sekolah memutuskan. */
class GradeCorrectionServiceImplement extends Service
{
    public function __construct(
        protected GradeCorrectionRepository $mainRepository,
        protected GradeRepository $grades,
        protected GradeServiceImplement $gradeService,
    ) {}

    public function page(User $user, ?string $status): array
    {
        $reviewer = $this->canReview();
        $page = $this->mainRepository->paginate($status, $reviewer ? null : $user->id);
        $names = $this->mainRepository->studentNames(collect($page->items())->flatMap(fn (GradeCorrection $row) => array_column($row->changes, 'enrollment_id'))->unique()->values()->all());

        return [
            'corrections' => collect($page->items())->map(fn (GradeCorrection $row) => [
                'id' => $row->id, 'class_name' => $row->schoolClass?->name, 'subject' => $row->subject?->name, 'semester' => $row->semester,
                'assessment_name' => $row->assessment_name, 'assessment_date' => $row->assessment_date->format('Y-m-d'), 'max_score' => (float) $row->max_score,
                'reason' => $row->reason, 'status' => $row->status->value, 'status_label' => $row->status->label(), 'review_note' => $row->review_note,
                'requested_by' => $row->requester?->name, 'requested_at' => SchoolClock::display($row->created_at),
                'reviewed_by' => $row->reviewer?->name, 'reviewed_at' => SchoolClock::display($row->reviewed_at),
                'changes' => array_map(fn (array $item) => [...$item, 'name' => $names->get($item['enrollment_id'], 'Siswa dihapus')], $row->changes),
            ])->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
            'selected_status' => $status, 'statuses' => GradeCorrectionStatus::options(), 'can_review' => $reviewer,
        ];
    }

    /** Jumlah yang menunggu keputusan; null bila pengguna bukan pemutus. */
    public function pendingForReviewer(): ?int
    {
        return $this->canReview() ? $this->mainRepository->pendingCount() : null;
    }

    public function request(User $user, array $data): void
    {
        $assessment = $this->gradeService->resolveAssessment($user, $data);
        if (! $assessment['locked']) {
            throw ValidationException::withMessages(['students' => 'Nilai asesmen ini belum terkunci, jadi bisa langsung disimpan tanpa persetujuan.']);
        }
        $stored = $assessment['stored'];
        $data = [
            ...$assessment['data'],
            'assessment_name' => $stored['name'] ?? $data['assessment_name'],
            'assessment_date' => $stored['date'] ?? $assessment['data']['assessment_date'],
            'max_score' => $stored['max_score'] ?? $data['max_score'],
        ];
        $changes = $this->changes($data);

        DB::transaction(function () use ($user, $data, $changes) {
            if ($this->mainRepository->hasPending($data)) {
                throw ValidationException::withMessages(['students' => 'Masih ada koreksi untuk asesmen ini yang menunggu persetujuan.']);
            }
            $this->mainRepository->submit([
                ...collect($data)->only(['school_class_id', 'academic_year_id', 'subject_id', 'semester', 'assessment_name', 'assessment_date', 'category', 'max_score', 'reason'])->all(),
                'changes' => $changes, 'requested_by' => $user->id,
            ]);
        });
    }

    public function review(User $user, int $id, GradeCorrectionStatus $status, ?string $note): void
    {
        DB::transaction(function () use ($user, $id, $status, $note) {
            $correction = $this->mainRepository->lock($id) ?? abort(404);
            if ($correction->status !== GradeCorrectionStatus::PENDING) {
                throw ValidationException::withMessages(['record' => 'Koreksi ini sudah diputuskan.']);
            }
            if ($status === GradeCorrectionStatus::APPROVED) {
                $this->apply($correction, $user->id);
            }
            $this->mainRepository->review($correction, $status, $note, $user->id);
        });
    }

    /** @return non-empty-list<array{enrollment_id: int, old_score: ?float, score: float, old_note: string, note: string}> */
    private function changes(array $data): array
    {
        $roster = $this->roster($data);
        $changes = [];
        foreach ($data['students'] as $row) {
            $current = $roster[(int) $row['enrollment_id']]
                ?? throw ValidationException::withMessages(['students' => 'Daftar siswa berubah. Muat ulang halaman sebelum mengajukan koreksi.']);
            $old = $this->score($current['score']);
            $new = $this->score($row['score'] ?? null);
            $note = trim((string) ($row['note'] ?? ''));
            if ($new === $old && $note === $current['note']) {
                continue;
            }
            if ($new === null) {
                throw ValidationException::withMessages(['students' => "Nilai {$current['name']} tidak bisa dikosongkan. Isi nilai yang benar."]);
            }
            if ($new > (float) $data['max_score']) {
                throw ValidationException::withMessages(['students' => "Nilai {$current['name']} melebihi nilai maksimum {$data['max_score']}."]);
            }
            $changes[] = ['enrollment_id' => (int) $row['enrollment_id'], 'old_score' => $old, 'score' => $new, 'old_note' => $current['note'], 'note' => $note];
        }

        return $changes ?: throw ValidationException::withMessages(['students' => 'Belum ada nilai yang diubah.']);
    }

    private function apply(GradeCorrection $correction, int $userId): void
    {
        $data = [
            ...$correction->only(['school_class_id', 'academic_year_id', 'subject_id', 'semester', 'assessment_name', 'category']),
            'assessment_date' => $correction->assessment_date->format('Y-m-d'), 'max_score' => (float) $correction->max_score,
        ];
        $roster = $this->roster($data);
        $stored = $this->gradeService->findAssessment($data);
        $sameScale = $stored === null || round((float) $stored['max_score'], 2) === round($data['max_score'], 2);
        foreach ($correction->changes as $item) {
            $current = $roster[$item['enrollment_id']] ?? null;
            if (! $sameScale || $current === null || $this->score($current['score']) !== $this->score($item['old_score']) || $current['note'] !== $item['old_note']) {
                throw ValidationException::withMessages(['record' => 'Nilai atau daftar siswa sudah berubah sejak koreksi ini diajukan. Tolak permintaan ini dan minta guru mengajukan ulang.']);
            }
        }
        // Tanggal dan jenis mengikuti yang tersimpan sekarang; koreksi hanya mengubah nilai dan catatan.
        $this->grades->saveGrades([
            ...$data, 'assessment_date' => $stored['date'] ?? $data['assessment_date'], 'category' => $stored['category'] ?? $data['category'],
            'students' => $correction->changes,
        ], $userId);
    }

    /** @return array<int, array{name: string, score: mixed, note: string}> */
    private function roster(array $data): array
    {
        return collect($this->grades->gradeRoster((int) $data['school_class_id'], (int) $data['academic_year_id'], (int) $data['subject_id'], (int) $data['semester'], $data['assessment_name']))
            ->keyBy('enrollment_id')->all();
    }

    private function score(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : round((float) $value, 2);
    }

    private function canReview(): bool
    {
        return in_array(TenantContext::active()->role(), [SchoolRole::ADMIN, SchoolRole::STAFF], true);
    }
}

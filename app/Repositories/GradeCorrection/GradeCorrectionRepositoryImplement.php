<?php

namespace App\Repositories\GradeCorrection;

use App\Enums\GradeCorrectionStatus;
use App\Models\GradeCorrection;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Repositories\Concerns\RecordsAudit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Implementations\Eloquent;

class GradeCorrectionRepositoryImplement extends Eloquent implements GradeCorrectionRepository
{
    use RecordsAudit;

    public function __construct(protected GradeCorrection $model) {}

    public function paginate(?string $status, ?int $requesterId): LengthAwarePaginator
    {
        return GradeCorrection::query()->with(['schoolClass:id,name', 'subject:id,name', 'requester:id,name', 'reviewer:id,name'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($requesterId, fn ($query) => $query->where('requested_by', $requesterId))
            ->orderByRaw('case when status = ? then 0 else 1 end', [GradeCorrectionStatus::PENDING->value])
            ->orderByDesc('id')->paginate(15)->withQueryString();
    }

    public function pendingCount(): int
    {
        return GradeCorrection::query()->where('status', GradeCorrectionStatus::PENDING)->count();
    }

    public function hasPending(array $assessment): bool
    {
        // Kelas dikunci supaya dua permintaan bersamaan tidak sama-sama lolos.
        SchoolClass::query()->whereKey($assessment['school_class_id'])->lockForUpdate()->first();

        return GradeCorrection::query()->where('status', GradeCorrectionStatus::PENDING)
            ->where(collect($assessment)->only(['school_class_id', 'academic_year_id', 'subject_id', 'semester', 'assessment_name'])->all())->exists();
    }

    public function submit(array $data): void
    {
        $row = GradeCorrection::query()->create([...$data, 'status' => GradeCorrectionStatus::PENDING]);
        $this->audit('grade-corrections', $row->id, null, ['status' => $row->status->label(), 'reason' => $row->reason, 'students' => count($row->changes)]);
    }

    public function lock(int $id): ?GradeCorrection
    {
        return GradeCorrection::query()->lockForUpdate()->find($id);
    }

    public function review(GradeCorrection $correction, GradeCorrectionStatus $status, ?string $note, int $userId): void
    {
        $old = ['status' => $correction->status->label(), 'review_note' => $correction->review_note];
        $correction->update(['status' => $status, 'review_note' => $note, 'reviewed_by' => $userId, 'reviewed_at' => now()]);
        $this->audit('grade-corrections', $correction->id, $old, ['status' => $status->label(), 'review_note' => $note]);
    }

    public function studentNames(array $enrollmentIds): Collection
    {
        return StudentEnrollment::query()->with(['student' => fn ($query) => $query->withTrashed()])->whereIn('id', $enrollmentIds)->get()
            ->mapWithKeys(fn (StudentEnrollment $row) => [$row->id => (string) $row->student?->name]);
    }
}

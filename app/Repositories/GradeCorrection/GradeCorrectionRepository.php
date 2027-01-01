<?php

namespace App\Repositories\GradeCorrection;

use App\Enums\GradeCorrectionStatus;
use App\Models\GradeCorrection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface GradeCorrectionRepository extends Repository
{
    /** @param int|null $requesterId null = seluruh permintaan sekolah */
    public function paginate(?string $status, ?int $requesterId): LengthAwarePaginator;

    public function pendingCount(): int;

    public function hasPending(array $assessment): bool;

    public function submit(array $data): void;

    public function lock(int $id): ?GradeCorrection;

    public function review(GradeCorrection $correction, GradeCorrectionStatus $status, ?string $note, int $userId): void;

    /**
     * @param  list<int>  $enrollmentIds
     * @return Collection<int, string> nama siswa per penempatan
     */
    public function studentNames(array $enrollmentIds): Collection;
}

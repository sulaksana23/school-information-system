<?php

namespace App\Repositories\Admission;

use App\Enums\AdmissionDocumentType;
use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionPeriod;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface AdmissionRepository extends Repository
{
    // Halaman publik: tamu tidak punya konteks sekolah, jadi school_id selalu eksplisit.
    public function openPeriod(int $schoolId, string $today): ?AdmissionPeriod;

    /** @return list<string> */
    public function studyPrograms(int $schoolId, int $gradeLevel): array;

    public function alreadyApplied(int $schoolId, int $periodId, array $data): bool;

    public function createPublic(int $schoolId, int $periodId, array $data): AdmissionApplication;

    public function findPublic(int $schoolId, string $registrationNumber, string $birthDate): ?AdmissionApplication;

    /** Mencatat berkas; berkas lama dengan jenis sama diganti. @return string|null path lama */
    public function saveDocument(AdmissionApplication $application, AdmissionDocumentType $type, string $path, string $mime, int $size): ?string;

    // Area pengelola: memakai sekolah aktif.
    /** @return Collection<int, AdmissionPeriod> */
    public function periods(): Collection;

    /** @return list<array{value: int, label: string}> */
    public function yearOptions(): array;

    /** @return list<array{value: int, label: string}> */
    public function classOptions(): array;

    public function savePeriod(?int $id, array $data): void;

    public function deletePeriod(int $id): bool;

    /** @return array<string, int> jumlah per status */
    public function counts(?int $periodId): array;

    public function paginate(array $filters): LengthAwarePaginator;

    /** @return Collection<int, AdmissionApplication> */
    public function matching(array $filters): Collection;

    public function lockApplication(int $id): ?AdmissionApplication;

    /** Pendaftar yang sudah menempati kuota (diterima atau sudah menjadi siswa). */
    public function seatsTaken(int $periodId, int $exceptId): int;

    public function updateStatus(AdmissionApplication $application, AdmissionStatus $status, ?string $note): void;

    public function nisnInUse(string $nisn): bool;

    public function enroll(AdmissionApplication $application, string $studentNumber, ?int $classId): Student;

    public function document(int $applicationId, int $documentId): ?AdmissionDocument;

    /** @return list<string> */
    public function documentPaths(AdmissionApplication $application): array;

    public function deleteApplication(AdmissionApplication $application): void;
}

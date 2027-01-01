<?php

namespace App\Repositories\CourseSelection;

use App\Enums\CourseSelectionStatus;
use App\Models\AcademicYear;
use App\Models\CourseSelection;
use App\Models\StudentEnrollment;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface CourseSelectionRepository extends Repository
{
    public function openSemester(): ?int;

    public function setOpenSemester(?int $semester): void;

    public function activeYear(): ?AcademicYear;

    public function activeEnrollmentForUser(int $userId): ?StudentEnrollment;

    public function enrollment(int $enrollmentId): ?StudentEnrollment;

    /** @return Collection<int, StudentEnrollment> mahasiswa aktif; $homeroomTeacherId membatasi ke kelas walinya */
    public function enrollments(int $yearId, ?int $classId, ?int $homeroomTeacherId): Collection;

    /** @return list<array{value: int, label: string}> */
    public function classOptions(?int $homeroomTeacherId): array;

    /** @return list<array<string, mixed>> mata kuliah yang dibuka: penugasan dosen pada tahun itu beserta jadwalnya */
    public function offerings(int $yearId): array;

    public function selection(int $enrollmentId, int $semester): ?CourseSelection;

    /** @return Collection<int, CourseSelection> per student_enrollment_id */
    public function selections(array $enrollmentIds, int $semester): Collection;

    /** @param list<array{school_class_id: int, subject_id: int}> $items */
    public function save(int $enrollmentId, int $semester, array $items, CourseSelectionStatus $status): CourseSelection;

    public function review(CourseSelection $selection, CourseSelectionStatus $status, ?string $note, int $userId): void;

    public function hasGrades(CourseSelection $selection): bool;
}

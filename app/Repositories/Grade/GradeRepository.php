<?php

namespace App\Repositories\Grade;

use App\Models\User;
use Itmm\EasyRepository\Repository;

interface GradeRepository extends Repository
{
    public function catalogRecords(string $section): array;

    public function availableClasses(User $user, ?int $yearId = null): array;

    public function availableSubjects(User $user, int $classId, int $yearId): array;

    public function teacherCanAccess(User $user, int $classId, int $yearId, ?int $subjectId = null): bool;

    public function gradeRoster(int $classId, int $yearId, int $subjectId, int $semester, string $assessmentName): array;

    /** @return list<array{name: string, semester: int, date: ?string, max_score: float}> */
    public function assessments(int $classId, int $yearId, int $subjectId): array;

    public function semesterForDate(int $yearId, string $date): int;

    public function classYearSubjectShareTenant(int $classId, int $yearId, int $subjectId): bool;

    public function saveGrades(array $data, int $userId): void;
}

<?php

namespace App\Repositories\Promotion;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface PromotionRepository extends Repository
{
    /** @return Collection<int, AcademicYear> */
    public function years(): Collection;

    /** @return Collection<int, SchoolClass> */
    public function classes(): Collection;

    /** @return Collection<int, StudentEnrollment> penempatan aktif satu kelas, lengkap dengan rapor semester 2 */
    public function activeEnrollments(int $classId, int $yearId): Collection;

    /** @return list<int> siswa yang sudah ditempatkan pada tahun ajaran itu */
    public function placedStudentIds(array $studentIds, int $yearId): array;

    public function move(StudentEnrollment $enrollment, int $classId, AcademicYear $year): void;

    public function graduate(StudentEnrollment $enrollment): void;
}

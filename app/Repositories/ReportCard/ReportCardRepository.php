<?php

namespace App\Repositories\ReportCard;

use App\Models\AcademicYear;
use App\Models\ReportCard;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface ReportCardRepository extends Repository
{
    public function student(int $studentId): ?Student;

    public function studentForUser(int $userId): ?Student;

    public function teacherForUser(int $userId): ?Teacher;

    /** @return list<array{value: int, label: string, active: bool}> */
    public function yearOptions(): array;

    /** @return list<array{value: int, label: string}> tahun ajaran yang punya penempatan siswa ini */
    public function yearsForStudent(int $studentId): array;

    /** @return list<array{value: int, label: string}> kelas berisi siswa; dibatasi ke wali kelas bila diberikan */
    public function classOptions(int $yearId, ?int $homeroomTeacherId): array;

    public function enrollment(int $studentId, int $yearId): ?StudentEnrollment;

    public function enrollmentById(int $enrollmentId): ?StudentEnrollment;

    /** @return Collection<int, StudentEnrollment> siswa aktif dan selesai pada kelas dan tahun ini */
    public function classEnrollments(int $classId, int $yearId): Collection;

    /** Semester terakhir yang sudah punya nilai. */
    public function latestGradedSemester(int $yearId, ?int $classId = null, ?int $enrollmentId = null): ?int;

    /** @return list<array<string, mixed>> nilai per asesmen */
    public function assessments(int $enrollmentId, int $semester): array;

    /** @return array{present: int, sick: int, excused: int, absent: int, total: int} */
    public function attendance(int $enrollmentId, AcademicYear $year, int $semester): array;

    /** @return array<int, array<int, float>> enrollment => [mapel => nilai akhir] */
    public function classSubjectAverages(int $classId, int $yearId, int $semester): array;

    /** @return list<array<string, mixed>> nilai akhir tiap mapel per semester sepanjang studi, terlama dulu */
    public function studyHistory(int $studentId): array;

    public function reportCard(int $enrollmentId, int $semester): ?ReportCard;

    /** @return Collection<int, ReportCard> berkunci id penempatan */
    public function reportCards(array $enrollmentIds, int $semester): Collection;

    /** @return list<array{academic_year_id: int, semester: int, year_name: string|null, published_at: string|null}> */
    public function publishedFor(int $studentId): array;

    public function save(int $enrollmentId, int $semester, array $data, int $userId): ReportCard;

    /**
     * Terbitkan atau tarik rapor banyak siswa sekaligus.
     *
     * @return list<int> penempatan yang statusnya berubah
     */
    public function setPublished(array $enrollmentIds, int $semester, bool $published, int $userId): array;

    /** Simpan isi rapor saat terbit, supaya koreksi nilai sesudahnya tidak mengubahnya. */
    public function storePublishedDocument(int $enrollmentId, int $semester, array $document): void;

    public function schoolProfile(): array;
}

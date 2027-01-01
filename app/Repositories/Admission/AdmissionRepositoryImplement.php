<?php

namespace App\Repositories\Admission;

use App\Enums\AdmissionDocumentType;
use App\Enums\AdmissionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionPeriod;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Repositories\Concerns\RecordsAudit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Implementations\Eloquent;

class AdmissionRepositoryImplement extends Eloquent implements AdmissionRepository
{
    use RecordsAudit;

    /** Tanpa huruf/angka yang mudah tertukar (0/O, 1/I/L). */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function __construct(protected AdmissionApplication $model) {}

    public function openPeriod(int $schoolId, string $today): ?AdmissionPeriod
    {
        return AdmissionPeriod::query()->withoutGlobalScope('tenant')
            ->with(['academicYear' => fn ($query) => $query->withoutGlobalScope('tenant')])
            ->where('school_id', $schoolId)->whereDate('opens_on', '<=', $today)->whereDate('closes_on', '>=', $today)
            ->orderBy('closes_on')->orderBy('id')->first();
    }

    public function studyPrograms(int $schoolId, int $gradeLevel): array
    {
        return SchoolClass::query()->withoutGlobalScope('tenant')->where('school_id', $schoolId)->where('grade_level', $gradeLevel)
            ->whereNotNull('study_program')->distinct()->orderBy('study_program')->pluck('study_program')->all();
    }

    public function alreadyApplied(int $schoolId, int $periodId, array $data): bool
    {
        return $this->publicQuery($schoolId)->where('admission_period_id', $periodId)
            ->where('name', $data['name'])->whereDate('birth_date', $data['birth_date'])->where('phone', $data['phone'])->exists();
    }

    public function createPublic(int $schoolId, int $periodId, array $data): AdmissionApplication
    {
        do {
            $number = '';
            for ($i = 0; $i < 10; $i++) {
                $number .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (AdmissionApplication::query()->withoutGlobalScope('tenant')->where('registration_number', $number)->exists());

        return AdmissionApplication::query()->create([
            ...$data, 'school_id' => $schoolId, 'admission_period_id' => $periodId,
            'registration_number' => $number, 'status' => AdmissionStatus::SUBMITTED,
        ]);
    }

    public function findPublic(int $schoolId, string $registrationNumber, string $birthDate): ?AdmissionApplication
    {
        return $this->publicQuery($schoolId)
            ->with([
                'period' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'documents' => fn ($query) => $query->withoutGlobalScope('tenant'),
            ])
            ->where('registration_number', $registrationNumber)->whereDate('birth_date', $birthDate)->first();
    }

    public function saveDocument(AdmissionApplication $application, AdmissionDocumentType $type, string $path, string $mime, int $size): ?string
    {
        $document = AdmissionDocument::query()->withoutGlobalScope('tenant')
            ->where('admission_application_id', $application->id)->where('type', $type)->lockForUpdate()->first();
        $old = $document?->path;
        $values = ['path' => $path, 'mime' => $mime, 'size' => $size];
        if ($document === null) {
            AdmissionDocument::query()->create([
                ...$values, 'school_id' => $application->school_id, 'admission_application_id' => $application->id, 'type' => $type,
            ]);
        } else {
            $document->update($values);
        }

        return $old;
    }

    public function periods(): Collection
    {
        return AdmissionPeriod::query()->with('academicYear')->withCount('applications')->orderByDesc('opens_on')->orderByDesc('id')->get();
    }

    public function yearOptions(): array
    {
        return AcademicYear::query()->orderByDesc('starts_at')->get()->map(fn ($row) => ['value' => $row->id, 'label' => $row->name])->all();
    }

    public function classOptions(): array
    {
        return SchoolClass::query()->orderBy('grade_level')->orderBy('section')->get()->map(fn ($row) => ['value' => $row->id, 'label' => $row->name])->all();
    }

    public function savePeriod(?int $id, array $data): void
    {
        $period = $id === null ? new AdmissionPeriod : AdmissionPeriod::query()->findOrFail($id);
        $period->fill($data)->save();
    }

    public function deletePeriod(int $id): bool
    {
        $period = AdmissionPeriod::query()->findOrFail($id);
        if ($period->applications()->exists()) {
            return false;
        }
        $period->delete();

        return true;
    }

    public function counts(?int $periodId): array
    {
        return AdmissionApplication::query()->when($periodId, fn (Builder $query) => $query->where('admission_period_id', $periodId))
            ->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($value) => (int) $value)->all();
    }

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->listing($filters)->paginate(25)->withQueryString();
    }

    public function matching(array $filters): Collection
    {
        return $this->listing($filters)->get();
    }

    public function lockApplication(int $id): ?AdmissionApplication
    {
        $periodId = AdmissionApplication::query()->whereKey($id)->value('admission_period_id');
        // Gelombang dikunci supaya dua penerimaan bersamaan tidak melewati kuota.
        AdmissionPeriod::query()->whereKey($periodId)->lockForUpdate()->first();

        return AdmissionApplication::query()->with('period.academicYear')->lockForUpdate()->find($id);
    }

    public function seatsTaken(int $periodId, int $exceptId): int
    {
        return AdmissionApplication::query()->where('admission_period_id', $periodId)->whereKeyNot($exceptId)
            ->whereIn('status', [AdmissionStatus::ACCEPTED, AdmissionStatus::ENROLLED])->count();
    }

    public function updateStatus(AdmissionApplication $application, AdmissionStatus $status, ?string $note): void
    {
        $old = $this->snapshot($application);
        $application->update(['status' => $status, 'note' => $note]);
        $this->audit('admissions', $application->id, $old, $this->snapshot($application));
    }

    public function nisnInUse(string $nisn): bool
    {
        return Student::query()->where('nisn', $nisn)->exists();
    }

    public function enroll(AdmissionApplication $application, string $studentNumber, ?int $classId): Student
    {
        $student = Student::query()->create([
            'student_number' => $studentNumber, 'nisn' => $application->nisn, 'name' => $application->name, 'gender' => $application->gender,
            'birth_date' => $application->birth_date, 'phone' => $application->phone, 'address' => $application->address, 'status' => StudentStatus::ACTIVE,
        ]);
        $this->audit('students', $student->id, null, ['student_number' => $student->student_number, 'name' => $student->name]);
        if ($classId !== null) {
            StudentEnrollment::query()->create([
                'student_id' => $student->id, 'school_class_id' => $classId, 'academic_year_id' => $application->period->academic_year_id,
                'enrolled_at' => $application->period->academicYear->starts_at, 'status' => EnrollmentStatus::ACTIVE,
            ]);
        }
        $old = $this->snapshot($application);
        $application->update(['status' => AdmissionStatus::ENROLLED, 'student_id' => $student->id]);
        $this->audit('admissions', $application->id, $old, $this->snapshot($application));

        return $student;
    }

    public function document(int $applicationId, int $documentId): ?AdmissionDocument
    {
        return AdmissionDocument::query()->with('application')->where('admission_application_id', $applicationId)->find($documentId);
    }

    public function documentPaths(AdmissionApplication $application): array
    {
        return $application->documents()->pluck('path')->all();
    }

    public function deleteApplication(AdmissionApplication $application): void
    {
        $this->audit('admissions', $application->id, $this->snapshot($application), ['deleted' => 'Ya'], 'deleted');
        $application->delete();
    }

    private function publicQuery(int $schoolId): Builder
    {
        return AdmissionApplication::query()->withoutGlobalScope('tenant')->where('school_id', $schoolId);
    }

    private function listing(array $filters): Builder
    {
        $term = trim((string) ($filters['search'] ?? ''));

        return AdmissionApplication::query()->with(['period', 'documents'])
            ->when($filters['admission_period_id'] ?? null, fn (Builder $query, $id) => $query->where('admission_period_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('status', $status))
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('registration_number', 'like', $like)->orWhere('nisn', 'like', $like));
            })
            ->orderByDesc('id');
    }

    private function snapshot(AdmissionApplication $application): array
    {
        return ['registration_number' => $application->registration_number, 'status' => $application->status->label(), 'note' => $application->note];
    }
}

<?php

namespace App\Services\Admission;

use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPeriod;
use App\Models\School;
use App\Repositories\Admission\AdmissionRepository;
use App\Repositories\Landing\LandingRepository;
use App\Support\SchoolClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

/** Penerimaan siswa/mahasiswa baru: formulir publik, seleksi, sampai menjadi siswa. */
class AdmissionServiceImplement extends Service
{
    public function __construct(
        protected AdmissionRepository $mainRepository,
        protected LandingRepository $landing,
    ) {}

    public function publicPage(): array
    {
        $school = $this->publicSchool();
        $period = $school === null ? null : $this->mainRepository->openPeriod($school->id, SchoolClock::today());

        return [
            'school' => $school === null ? null : [
                'name' => $school->name, 'logo_url' => $school->logoUrl(), 'phone' => $school->phone, 'email' => $school->email,
                'is_college' => (bool) $school->level?->isCollege(),
            ],
            'period' => $period === null ? null : [
                'name' => $period->name, 'year_name' => $period->academicYear->name, 'closes_on' => $period->closes_on->format('Y-m-d'),
                'quota' => $period->quota, 'description' => $period->description,
            ],
            'study_programs' => $period === null ? [] : $this->mainRepository->studyPrograms($school->id, $school->level?->gradeRange()[0] ?? 1),
            'today' => SchoolClock::today(),
        ];
    }

    /** @return string nomor pendaftaran */
    public function register(array $data): string
    {
        $school = $this->publicSchool() ?? abort(404);
        $period = $this->mainRepository->openPeriod($school->id, SchoolClock::today());
        if ($period === null) {
            throw ValidationException::withMessages(['record' => 'Pendaftaran sedang ditutup.']);
        }
        if ($this->mainRepository->alreadyApplied($school->id, $period->id, $data)) {
            throw ValidationException::withMessages(['record' => 'Pendaftaran ini sudah kami terima. Gunakan nomor pendaftaran yang pernah diberikan, atau hubungi sekolah bila lupa.']);
        }

        return $this->mainRepository->createPublic($school->id, $period->id, $data)->registration_number;
    }

    public function status(string $registrationNumber, string $birthDate): array
    {
        $school = $this->publicSchool() ?? abort(404);
        $application = $this->mainRepository->findPublic($school->id, strtoupper(trim($registrationNumber)), $birthDate);
        if ($application === null) {
            throw ValidationException::withMessages(['registration_number' => 'Data tidak ditemukan. Periksa nomor pendaftaran dan tanggal lahir.']);
        }

        return [
            'registration_number' => $application->registration_number, 'name' => $application->name, 'period' => $application->period->name,
            'status' => $application->status->value, 'status_label' => $application->status->label(), 'note' => $application->note,
        ];
    }

    public function page(array $filters): array
    {
        $filters = [
            'admission_period_id' => isset($filters['admission_period_id']) ? (int) $filters['admission_period_id'] : null,
            'status' => $filters['status'] ?? null, 'search' => $filters['search'] ?? null,
        ];
        $page = $this->mainRepository->paginate($filters);
        $today = SchoolClock::today();

        return [
            'periods' => $this->mainRepository->periods()->map(fn (AdmissionPeriod $row) => [
                'id' => $row->id, 'name' => $row->name, 'academic_year_id' => $row->academic_year_id, 'year_name' => $row->academicYear->name,
                'opens_on' => $row->opens_on->format('Y-m-d'), 'closes_on' => $row->closes_on->format('Y-m-d'), 'quota' => $row->quota,
                'description' => $row->description, 'applications_count' => $row->applications_count,
                'is_open' => $row->opens_on->format('Y-m-d') <= $today && $row->closes_on->format('Y-m-d') >= $today,
            ])->all(),
            'applications' => collect($page->items())->map($this->row(...))->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
            'counts' => $this->mainRepository->counts($filters['admission_period_id']),
            'filters' => $filters, 'statuses' => AdmissionStatus::options(),
            'years' => $this->mainRepository->yearOptions(), 'classes' => $this->mainRepository->classOptions(),
        ];
    }

    public function savePeriod(?int $id, array $data): void
    {
        $this->mainRepository->savePeriod($id, $data);
    }

    public function deletePeriod(int $id): void
    {
        if (! $this->mainRepository->deletePeriod($id)) {
            throw ValidationException::withMessages(['record' => 'Gelombang yang sudah memiliki pendaftar tidak bisa dihapus. Ubah tanggal tutupnya bila pendaftaran selesai.']);
        }
    }

    public function decide(int $id, AdmissionStatus $status, ?string $note): void
    {
        DB::transaction(function () use ($id, $status, $note) {
            $application = $this->openApplication($id);
            $quota = $application->period->quota;
            if ($status === AdmissionStatus::ACCEPTED && $quota !== null && $this->mainRepository->seatsTaken($application->admission_period_id, $application->id) >= $quota) {
                throw ValidationException::withMessages(['status' => "Kuota {$quota} kursi pada {$application->period->name} sudah penuh."]);
            }
            $this->mainRepository->updateStatus($application, $status, $note);
        });
    }

    public function enroll(int $id, string $studentNumber, ?int $classId): string
    {
        return DB::transaction(function () use ($id, $studentNumber, $classId) {
            $application = $this->openApplication($id);
            if ($application->status !== AdmissionStatus::ACCEPTED) {
                throw ValidationException::withMessages(['record' => 'Hanya pendaftar yang diterima yang bisa dijadikan siswa.']);
            }
            if ($application->nisn !== null && $this->mainRepository->nisnInUse($application->nisn)) {
                throw ValidationException::withMessages(['record' => "NISN {$application->nisn} sudah dipakai siswa lain. Periksa data siswa yang ada."]);
            }

            return $this->mainRepository->enroll($application, $studentNumber, $classId)->name;
        });
    }

    public function deleteApplication(int $id): void
    {
        DB::transaction(fn () => $this->mainRepository->deleteApplication($this->openApplication($id)));
    }

    /** @return list<list<string|null>> */
    public function exportRows(array $filters): array
    {
        return [
            ['No. pendaftaran', 'Gelombang', 'Nama', 'NISN', 'Jenis kelamin', 'Tanggal lahir', 'Asal sekolah', 'Program', 'Wali', 'Telepon', 'Email', 'Alamat', 'Status'],
            ...$this->mainRepository->matching($filters)->map(fn (AdmissionApplication $item) => [
                $item->registration_number, $item->period->name, $item->name, $item->nisn, $item->gender->label(), $item->birth_date->format('Y-m-d'),
                $item->previous_school, $item->study_program, $item->guardian_name, $item->phone, $item->email, $item->address, $item->status->label(),
            ])->all(),
        ];
    }

    private function openApplication(int $id): AdmissionApplication
    {
        $application = $this->mainRepository->lockApplication($id) ?? abort(404);
        if ($application->status === AdmissionStatus::ENROLLED) {
            throw ValidationException::withMessages(['record' => 'Pendaftar ini sudah menjadi siswa.']);
        }

        return $application;
    }

    private function publicSchool(): ?School
    {
        $configured = config('landing.school_id');

        return $this->landing->publicSchool(is_numeric($configured) ? (int) $configured : null);
    }

    private function row(AdmissionApplication $item): array
    {
        return [
            'id' => $item->id, 'registration_number' => $item->registration_number, 'period' => $item->period->name, 'name' => $item->name,
            'nisn' => $item->nisn, 'gender_label' => $item->gender->label(), 'birth_date' => $item->birth_date->format('Y-m-d'),
            'previous_school' => $item->previous_school, 'study_program' => $item->study_program, 'guardian_name' => $item->guardian_name,
            'phone' => $item->phone, 'email' => $item->email, 'address' => $item->address, 'status' => $item->status->value,
            'status_label' => $item->status->label(), 'note' => $item->note, 'student_id' => $item->student_id,
            'registered_at' => SchoolClock::display($item->created_at),
        ];
    }
}

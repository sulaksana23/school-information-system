<?php

namespace App\Services\Admission;

use App\Enums\AdmissionDocumentType;
use App\Enums\AdmissionStatus;
use App\Mail\AdmissionMail;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionPeriod;
use App\Models\School;
use App\Repositories\Admission\AdmissionRepository;
use App\Repositories\Landing\LandingRepository;
use App\Services\Tenancy\TenantContext;
use App\Support\SchoolClock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;
use RuntimeException;
use Throwable;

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
                'documents' => $this->documentOptions($period->documents ?? []),
            ],
            'study_programs' => $period === null ? [] : $this->mainRepository->studyPrograms($school->id, $school->level?->gradeRange()[0] ?? 1),
            'today' => SchoolClock::today(),
        ];
    }

    /**
     * @param  array<string, UploadedFile|null>  $files
     * @return string nomor pendaftaran
     */
    public function register(array $data, array $files = []): string
    {
        $school = $this->publicSchool() ?? abort(404);
        $period = $this->mainRepository->openPeriod($school->id, SchoolClock::today());
        if ($period === null) {
            throw ValidationException::withMessages(['record' => 'Pendaftaran sedang ditutup.']);
        }
        if ($this->mainRepository->alreadyApplied($school->id, $period->id, $data)) {
            throw ValidationException::withMessages(['record' => 'Pendaftaran ini sudah kami terima. Gunakan nomor pendaftaran yang pernah diberikan, atau hubungi sekolah bila lupa.']);
        }

        $application = $this->withStoredFiles($files, $period, function (array $stored) use ($school, $period, $data) {
            $application = $this->mainRepository->createPublic($school->id, $period->id, $data);
            $this->recordFiles($application, $stored);

            return $application;
        });
        $this->notify($application, $school->name, 'Pendaftaran diterima', 'Pendaftaran sudah kami terima. Simpan nomor ini untuk memeriksa hasilnya, bersama tanggal lahir pendaftar.');

        return $application->registration_number;
    }

    /**
     * Berkas susulan dari pendaftar; berkas dengan jenis sama diganti.
     *
     * @param  array<string, UploadedFile|null>  $files
     */
    public function addDocuments(string $registrationNumber, string $birthDate, array $files): void
    {
        $application = $this->publicApplication($registrationNumber, $birthDate);
        if (! $this->acceptsDocuments($application)) {
            throw ValidationException::withMessages(['documents' => 'Berkas tidak bisa diubah lagi karena pendaftaran sudah diputuskan.']);
        }
        if (array_filter($files) === []) {
            throw ValidationException::withMessages(['documents' => 'Pilih minimal satu berkas.']);
        }
        $replaced = $this->withStoredFiles($files, $application->period, fn (array $stored) => $this->recordFiles($application, $stored));
        Storage::disk(AdmissionDocument::DISK)->delete($replaced);
    }

    public function document(int $applicationId, int $documentId): AdmissionDocument
    {
        $document = $this->mainRepository->document($applicationId, $documentId) ?? abort(404);
        abort_unless(Storage::disk(AdmissionDocument::DISK)->exists($document->path), 404);

        return $document;
    }

    public function status(string $registrationNumber, string $birthDate): array
    {
        $application = $this->publicApplication($registrationNumber, $birthDate);
        $received = $application->documents->map(fn (AdmissionDocument $row) => $row->type->value)->all();

        return [
            'registration_number' => $application->registration_number, 'name' => $application->name, 'period' => $application->period->name,
            'status' => $application->status->value, 'status_label' => $application->status->label(), 'note' => $application->note,
            'documents' => array_map(fn (array $item) => [...$item, 'received' => in_array($item['value'], $received, true)], $this->documentOptions($application->period->documents ?? [])),
            'can_upload' => $this->acceptsDocuments($application),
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
                'description' => $row->description, 'applications_count' => $row->applications_count, 'documents' => $row->documents ?? [],
                'is_open' => $row->opens_on->format('Y-m-d') <= $today && $row->closes_on->format('Y-m-d') >= $today,
            ])->all(),
            'applications' => collect($page->items())->map($this->row(...))->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
            'counts' => $this->mainRepository->counts($filters['admission_period_id']),
            'filters' => $filters, 'statuses' => AdmissionStatus::options(), 'document_types' => AdmissionDocumentType::options(),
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
        $changed = DB::transaction(function () use ($id, $status, $note) {
            $application = $this->openApplication($id);
            $quota = $application->period->quota;
            if ($status === AdmissionStatus::ACCEPTED && $quota !== null && $this->mainRepository->seatsTaken($application->admission_period_id, $application->id) >= $quota) {
                throw ValidationException::withMessages(['status' => "Kuota {$quota} kursi pada {$application->period->name} sudah penuh."]);
            }
            $previous = $application->status;
            $this->mainRepository->updateStatus($application, $status, $note);

            return $previous === $status ? null : $application;
        });
        $text = match ($status) {
            AdmissionStatus::VERIFIED => 'Data pendaftaran sudah kami periksa dan lengkap. Hasil seleksi akan kami kirim berikutnya.',
            AdmissionStatus::ACCEPTED => 'Selamat, pendaftar dinyatakan diterima. Sekolah akan menghubungi Anda untuk langkah berikutnya.',
            AdmissionStatus::REJECTED => 'Terima kasih sudah mendaftar. Pendaftar belum dapat kami terima pada gelombang ini.',
            default => null,
        };
        if ($changed !== null && $text !== null) {
            $this->notify($changed, (string) TenantContext::active()->school()?->name, 'Status pendaftaran: '.$status->label(), $text, $note);
        }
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
        $paths = DB::transaction(function () use ($id) {
            $application = $this->openApplication($id);
            $paths = $this->mainRepository->documentPaths($application);
            $this->mainRepository->deleteApplication($application);

            return $paths;
        });
        Storage::disk(AdmissionDocument::DISK)->delete($paths);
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

    private function publicApplication(string $registrationNumber, string $birthDate): AdmissionApplication
    {
        $school = $this->publicSchool() ?? abort(404);

        return $this->mainRepository->findPublic($school->id, strtoupper(trim($registrationNumber)), $birthDate)
            ?? throw ValidationException::withMessages(['registration_number' => 'Data tidak ditemukan. Periksa nomor pendaftaran dan tanggal lahir.']);
    }

    private function acceptsDocuments(AdmissionApplication $application): bool
    {
        return ($application->period->documents ?? []) !== []
            && in_array($application->status, [AdmissionStatus::SUBMITTED, AdmissionStatus::VERIFIED], true);
    }

    /**
     * @param  list<string>  $types
     * @return list<array{value: string, label: string}>
     */
    private function documentOptions(array $types): array
    {
        return array_values(array_filter(AdmissionDocumentType::options(), fn (array $item) => in_array($item['value'], $types, true)));
    }

    /**
     * Menyimpan berkas yang diminta gelombang ini, lalu menjalankan pencatatan
     * dalam transaksi. Bila pencatatan gagal, berkas yang baru disimpan dihapus.
     *
     * @template T
     *
     * @param  array<string, UploadedFile|null>  $files
     * @param  callable(array<string, array{path: string, mime: string, size: int}>): T  $record
     * @return T
     */
    private function withStoredFiles(array $files, AdmissionPeriod $period, callable $record): mixed
    {
        $stored = [];
        try {
            foreach (array_intersect_key(array_filter($files), array_flip($period->documents ?? [])) as $type => $file) {
                $path = $file->store(AdmissionDocument::FOLDER.'/'.$period->school_id, AdmissionDocument::DISK);
                if ($path === false) {
                    throw new RuntimeException('Berkas pendaftar tidak dapat disimpan.');
                }
                $stored[$type] = ['path' => $path, 'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize()];
            }

            return DB::transaction(fn () => $record($stored));
        } catch (Throwable $exception) {
            Storage::disk(AdmissionDocument::DISK)->delete(array_column($stored, 'path'));

            throw $exception;
        }
    }

    /**
     * @param  array<string, array{path: string, mime: string, size: int}>  $stored
     * @return list<string> path berkas lama yang tergantikan
     */
    private function recordFiles(AdmissionApplication $application, array $stored): array
    {
        $replaced = [];
        foreach ($stored as $type => $file) {
            $replaced[] = $this->mainRepository->saveDocument($application, AdmissionDocumentType::from($type), $file['path'], $file['mime'], $file['size']);
        }

        return array_values(array_filter($replaced));
    }

    /** Dikirim setelah respons, supaya SMTP yang lambat atau gagal tidak mengganggu pendaftaran. */
    private function notify(AdmissionApplication $application, string $schoolName, string $heading, string $text, ?string $note = null): void
    {
        $email = $application->email;
        if ($email === null) {
            return;
        }
        $mail = new AdmissionMail($schoolName, $heading, $text, $application->registration_number, $note);
        defer(function () use ($email, $mail) {
            try {
                Mail::to($email)->send($mail);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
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
            'documents' => $item->documents->map(fn (AdmissionDocument $row) => [
                'id' => $row->id, 'type' => $row->type->value, 'label' => $row->type->label(), 'size' => $row->size,
            ])->values()->all(),
            'missing_documents' => array_column(array_filter(
                $this->documentOptions($item->period->documents ?? []),
                fn (array $option) => ! $item->documents->contains(fn (AdmissionDocument $row) => $row->type->value === $option['value']),
            ), 'label'),
            'registered_at' => SchoolClock::display($item->created_at),
        ];
    }
}

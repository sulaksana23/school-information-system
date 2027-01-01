<?php

namespace App\Http\Controllers\Admission;

use App\Enums\AdmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admission\DecideAdmissionRequest;
use App\Http\Requests\Admission\EnrollAdmissionRequest;
use App\Http\Requests\Admission\SaveAdmissionPeriodRequest;
use App\Models\AdmissionDocument;
use App\Services\Admission\AdmissionService;
use App\Support\SchoolClock;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdmissionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('school/pages/SchoolAdmissions', AdmissionService::page($this->filters($request)));
    }

    public function export(Request $request): StreamedResponse
    {
        return Spreadsheet::download(AdmissionService::exportRows($this->filters($request)), 'pendaftar-'.SchoolClock::today().'.xlsx');
    }

    public function storePeriod(SaveAdmissionPeriodRequest $request): RedirectResponse
    {
        AdmissionService::savePeriod(null, $request->validated());

        return back()->with('success', 'Gelombang pendaftaran ditambahkan.');
    }

    public function updatePeriod(SaveAdmissionPeriodRequest $request, int $id): RedirectResponse
    {
        AdmissionService::savePeriod($id, $request->validated());

        return back()->with('success', 'Gelombang pendaftaran diperbarui.');
    }

    public function destroyPeriod(int $id): RedirectResponse
    {
        AdmissionService::deletePeriod($id);

        return back()->with('success', 'Gelombang pendaftaran dihapus.');
    }

    public function decide(DecideAdmissionRequest $request, int $id): RedirectResponse
    {
        $data = $request->validated();
        AdmissionService::decide($id, AdmissionStatus::from($data['status']), $data['note'] ?? null);

        return back()->with('success', 'Status pendaftar diperbarui.');
    }

    public function enroll(EnrollAdmissionRequest $request, int $id): RedirectResponse
    {
        $data = $request->validated();
        $name = AdmissionService::enroll($id, $data['student_number'], isset($data['school_class_id']) ? (int) $data['school_class_id'] : null);

        return back()->with('success', "{$name} sudah menjadi siswa.");
    }

    public function document(int $id, int $documentId): StreamedResponse
    {
        $document = AdmissionService::document($id, $documentId);
        $name = $document->application->registration_number.'-'.$document->type->value.'.'.pathinfo($document->path, PATHINFO_EXTENSION);

        // Berkas berasal dari publik: jenisnya dikunci dan isinya tidak boleh menjalankan skrip.
        return Storage::disk(AdmissionDocument::DISK)->response($document->path, $name, [
            'Content-Type' => $document->mime, 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'", 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        AdmissionService::deleteApplication($id);

        return back()->with('success', 'Data pendaftar dihapus.');
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'admission_period_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(AdmissionStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}

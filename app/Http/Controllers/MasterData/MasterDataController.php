<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\School\CatalogRequest;
use App\Http\Requests\School\ImportStudentsRequest;
use App\Http\Requests\School\UpdateSchoolProfileRequest;
use App\Services\Announcement\AnnouncementService;
use App\Services\GradeCorrection\GradeCorrectionService;
use App\Services\MasterData\MasterDataService;
use App\Support\SchoolClock;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataController extends Controller
{
    public function dashboard()
    {
        return Inertia::render('school/pages/SchoolDashboard', [
            'stats' => MasterDataService::dashboard(), 'announcements' => AnnouncementService::current(),
            'pending_corrections' => GradeCorrectionService::pendingForReviewer(),
        ]);
    }

    public function masterData()
    {
        return Inertia::render('school/pages/SchoolMasterData', [
            'sections' => MasterDataService::masterDataOverview(),
        ]);
    }

    public function profile()
    {
        return Inertia::render('school/pages/SchoolProfile', [
            'profile' => MasterDataService::profile(),
        ]);
    }

    public function updateProfile(UpdateSchoolProfileRequest $request)
    {
        MasterDataService::updateProfile($request->validated());

        return to_route('school.profile.index')->with('success', 'Profil sekolah berhasil diperbarui.');
    }

    public function catalog(Request $request, string $section)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return Inertia::render('school/pages/SchoolCatalog', MasterDataService::catalog($section, $filters['search'] ?? null));
    }

    public function storeCatalog(CatalogRequest $request, string $section)
    {
        MasterDataService::saveCatalog($section, null, $request->validated());

        return to_route($this->catalogRoute($section))->with('success', 'Data berhasil ditambahkan.');
    }

    public function updateCatalog(CatalogRequest $request, string $section, int $id)
    {
        MasterDataService::saveCatalog($section, $id, $request->validated());

        return to_route($this->catalogRoute($section))->with('success', 'Data berhasil diperbarui.');
    }

    public function destroyCatalog(string $section, int $id)
    {
        MasterDataService::deleteCatalog($section, $id);

        return to_route($this->catalogRoute($section))->with('success', 'Data berhasil dihapus.');
    }

    public function archiveCatalog(Request $request, string $section)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return Inertia::render('school/pages/SchoolCatalogArchive', MasterDataService::catalogArchive($section, $filters['search'] ?? null));
    }

    public function restoreCatalog(string $section, int $id)
    {
        MasterDataService::restoreCatalog($section, $id);

        return to_route('school.catalog.archive', ['section' => $section])->with('success', 'Data berhasil dipulihkan.');
    }

    public function exportStudents(Request $request)
    {
        return $this->studentSheet($request, 'data-siswa-'.SchoolClock::today(), fn (bool $csv) => MasterDataService::studentExportRows($csv));
    }

    public function studentImportTemplate(Request $request)
    {
        return $this->studentSheet($request, 'template-impor-siswa', fn () => [
            ['S-0001', '0012345678', 'Budi Santoso', 'male', '2010-01-31', '08123456789', 'Jl. Contoh No. 1', 'active'],
        ]);
    }

    public function importStudents(ImportStudentsRequest $request)
    {
        $imported = MasterDataService::importStudents($request->file('file'));

        return to_route('school.students.index')->with('success', "{$imported} siswa berhasil diimpor.");
    }

    /** @param callable(bool): iterable<list<string|null>> $rows menerima true bila formatnya CSV */
    private function studentSheet(Request $request, string $name, callable $rows): StreamedResponse
    {
        $csv = ($request->validate(['format' => ['nullable', 'in:csv,xlsx']])['format'] ?? 'xlsx') === 'csv';
        if (! $csv) {
            return Spreadsheet::download([MasterDataService::studentImportHeaders(), ...$rows(false)], $name.'.xlsx');
        }

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            foreach ([MasterDataService::studentImportHeaders(), ...$rows(true)] as $row) {
                fputcsv($handle, $row, ',', '"', '');
            }
            fclose($handle);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function catalogRoute(string $section): string
    {
        return match ($section) {
            'students' => 'school.students.index', 'teachers' => 'school.teachers.index',
            'classes' => 'school.classes.index', 'subjects' => 'school.subjects.index',
            'academic-years' => 'school.academic-years.index', default => abort(404),
        };
    }
}

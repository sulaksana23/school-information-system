<?php

namespace App\Http\Controllers\CourseSelection;

use App\Enums\CourseSelectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CourseSelection\ReviewCourseSelectionRequest;
use App\Http\Requests\CourseSelection\SaveCourseSelectionRequest;
use App\Services\CourseSelection\CourseSelectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourseSelectionController extends Controller
{
    private const FORM_PAGE = 'school/pages/SchoolCourseSelectionForm';

    private const PRINT_PAGE = 'school/pages/SchoolCourseSelectionPrint';

    public function index(Request $request): Response
    {
        return Inertia::render('school/pages/SchoolCourseSelections', CourseSelectionService::page($request->user(), $request->validate([
            'school_class_id' => ['nullable', 'integer', 'min:1'],
            'semester' => ['nullable', 'integer', 'in:1,2'],
        ])));
    }

    public function period(Request $request): RedirectResponse
    {
        $semester = $request->validate(['semester' => ['nullable', 'integer', 'in:1,2']])['semester'] ?? null;
        CourseSelectionService::setPeriod($semester === null ? null : (int) $semester);

        return back()->with('success', $semester === null ? 'Pengisian KRS ditutup.' : "Pengisian KRS semester {$semester} dibuka.");
    }

    public function show(Request $request, int $enrollmentId): Response
    {
        return Inertia::render(self::FORM_PAGE, CourseSelectionService::show($request->user(), $enrollmentId, $this->semester($request)));
    }

    public function update(SaveCourseSelectionRequest $request, int $enrollmentId): RedirectResponse
    {
        $data = $request->validated();
        CourseSelectionService::saveByReviewer($request->user(), $enrollmentId, (int) ($data['semester'] ?? 1), $data['courses']);

        return back()->with('success', 'KRS disimpan dan siap disetujui.');
    }

    public function review(ReviewCourseSelectionRequest $request, int $enrollmentId): RedirectResponse
    {
        $data = $request->validated();
        $status = CourseSelectionStatus::from($data['status']);
        CourseSelectionService::review($request->user(), $enrollmentId, (int) $data['semester'], $status, $data['note'] ?? null);

        return back()->with('success', $status === CourseSelectionStatus::APPROVED ? 'KRS disetujui.' : 'KRS dikembalikan ke mahasiswa.');
    }

    public function print(Request $request, int $enrollmentId): Response
    {
        return Inertia::render(self::PRINT_PAGE, CourseSelectionService::printForReviewer($request->user(), $enrollmentId, $this->semester($request)));
    }

    public function portal(Request $request): Response
    {
        return Inertia::render(self::FORM_PAGE, CourseSelectionService::portalPage($request->user()));
    }

    public function portalStore(SaveCourseSelectionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $submit = (bool) ($data['submit'] ?? false);
        CourseSelectionService::saveByStudent($request->user(), $data['courses'], $submit);

        return to_route('portal.course-selection')->with('success', $submit ? 'KRS diajukan ke dosen wali.' : 'Draf KRS disimpan.');
    }

    public function portalPrint(Request $request): Response
    {
        return Inertia::render(self::PRINT_PAGE, CourseSelectionService::printForPortal($request->user(), $this->semester($request)));
    }

    private function semester(Request $request): int
    {
        return (int) $request->validate(['semester' => ['required', 'integer', 'in:1,2']])['semester'];
    }
}

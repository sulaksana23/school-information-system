<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportCard\PublishReportCardsRequest;
use App\Http\Requests\ReportCard\UpdateReportCardRequest;
use App\Services\ReportCard\ReportCardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportCardController extends Controller
{
    private const PRINT_PAGE = 'school/pages/SchoolReportCardPrint';

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'min:1'],
            'school_class_id' => ['nullable', 'integer', 'min:1'],
            'semester' => ['nullable', 'integer', 'in:1,2'],
        ]);

        return Inertia::render('school/pages/SchoolReportCards', ReportCardService::classPage($request->user(), $filters));
    }

    public function show(Request $request, int $id): Response
    {
        $filters = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'min:1'],
            'semester' => ['nullable', 'integer', 'in:1,2'],
        ]);

        return Inertia::render('school/pages/SchoolReportCard', ReportCardService::page(
            $request->user(), $id,
            isset($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null,
            isset($filters['semester']) ? (int) $filters['semester'] : null,
        ));
    }

    public function update(UpdateReportCardRequest $request, int $enrollmentId): RedirectResponse
    {
        $data = $request->validated();
        $semester = (int) $data['semester'];
        unset($data['semester']);
        $enrollment = ReportCardService::save($request->user(), $enrollmentId, $semester, $data);

        return to_route('school.report-card.show', [
            'id' => $enrollment->student_id, 'academic_year_id' => $enrollment->academic_year_id, 'semester' => $semester,
        ])->with('success', 'Isian rapor berhasil disimpan.');
    }

    public function publish(PublishReportCardsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $published = (bool) $data['published'];
        $count = ReportCardService::publish($request->user(), (int) $data['school_class_id'],
            (int) $data['academic_year_id'], (int) $data['semester'], $published,
            isset($data['enrollment_id']) ? (int) $data['enrollment_id'] : null);

        return back()->with('success', $published ? "{$count} rapor diterbitkan ke portal." : "{$count} rapor ditarik dari portal.");
    }

    public function printStudent(Request $request, int $id): Response
    {
        $period = $this->period($request);

        return Inertia::render(self::PRINT_PAGE, ['documents' => ReportCardService::printStudent(
            $request->user(), $id, $period['academic_year_id'], $period['semester'])]);
    }

    public function printClass(Request $request, int $classId): Response
    {
        $period = $this->period($request);

        return Inertia::render(self::PRINT_PAGE, ['documents' => ReportCardService::printClass(
            $request->user(), $classId, $period['academic_year_id'], $period['semester'])]);
    }

    public function printPortal(Request $request): Response
    {
        $period = $this->period($request);

        return Inertia::render(self::PRINT_PAGE, ['documents' => ReportCardService::printForPortal(
            $request->user(), $period['academic_year_id'], $period['semester'])]);
    }

    public function transcript(int $id): Response
    {
        return Inertia::render('school/pages/SchoolTranscriptPrint', ReportCardService::transcript($id));
    }

    /** @return array{academic_year_id: int, semester: int} */
    private function period(Request $request): array
    {
        return array_map(intval(...), $request->validate([
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'semester' => ['required', 'integer', 'in:1,2'],
        ]));
    }
}

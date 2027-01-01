<?php

namespace App\Http\Controllers\GradeCorrection;

use App\Enums\GradeCorrectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\GradeCorrection\ReviewGradeCorrectionRequest;
use App\Http\Requests\GradeCorrection\StoreGradeCorrectionRequest;
use App\Services\GradeCorrection\GradeCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GradeCorrectionController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(GradeCorrectionStatus::class)], 'page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('school/pages/SchoolGradeCorrections', GradeCorrectionService::page($request->user(), $filters['status'] ?? null));
    }

    public function store(StoreGradeCorrectionRequest $request): RedirectResponse
    {
        GradeCorrectionService::request($request->user(), $request->validated());

        return to_route('school.grade-corrections.index')->with('success', 'Koreksi diajukan dan menunggu persetujuan.');
    }

    public function review(ReviewGradeCorrectionRequest $request, int $id): RedirectResponse
    {
        $data = $request->validated();
        $status = GradeCorrectionStatus::from($data['status']);
        GradeCorrectionService::review($request->user(), $id, $status, $data['note'] ?? null);

        return back()->with('success', $status === GradeCorrectionStatus::APPROVED ? 'Koreksi disetujui dan nilai diperbarui.' : 'Koreksi ditolak.');
    }
}

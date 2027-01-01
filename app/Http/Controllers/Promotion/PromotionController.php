<?php

namespace App\Http\Controllers\Promotion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\StorePromotionRequest;
use App\Services\Promotion\PromotionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PromotionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('school/pages/SchoolPromotions', PromotionService::page($request->validate([
            'academic_year_id' => ['nullable', 'integer', 'min:1'],
            'school_class_id' => ['nullable', 'integer', 'min:1'],
            'target_year_id' => ['nullable', 'integer', 'min:1'],
        ])));
    }

    public function store(StorePromotionRequest $request): RedirectResponse
    {
        $result = PromotionService::process($request->validated());

        return to_route('school.promotions.index', $request->only('academic_year_id', 'school_class_id', 'target_year_id'))
            ->with('success', "{$result['moved']} siswa ditempatkan di kelas baru, {$result['graduated']} siswa dinyatakan lulus.");
    }
}

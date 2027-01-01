<?php

namespace App\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admission\CheckAdmissionRequest;
use App\Http\Requests\Admission\RegisterAdmissionRequest;
use App\Services\Admission\AdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Formulir PPDB/PMB untuk umum, tanpa login. */
class PublicAdmissionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('landing/pages/AdmissionIndex', [
            ...AdmissionService::publicPage(),
            'registered_number' => $request->session()->get('admission_number'),
            'result' => $request->session()->get('admission_result'),
        ]);
    }

    public function store(RegisterAdmissionRequest $request): RedirectResponse
    {
        return to_route('admission.index')->with('admission_number', AdmissionService::register($request->safe()->except(['consent', 'website'])));
    }

    public function status(CheckAdmissionRequest $request): RedirectResponse
    {
        $data = $request->validated();

        return to_route('admission.index')->with('admission_result', AdmissionService::status($data['registration_number'], $data['birth_date']));
    }
}

<?php

namespace App\Http\Controllers\SchoolLogo;

use App\Http\Controllers\Controller;
use App\Http\Requests\SchoolLogo\StoreSchoolLogoRequest;
use App\Services\SchoolLogo\SchoolLogoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class SchoolLogoController extends Controller
{
    /** Publik: dipakai halaman depan. URL memuat versi, jadi aman disimpan lama di peramban. */
    public function show(int $id): Response
    {
        $logo = SchoolLogoService::logoOf($id);

        return response(base64_decode($logo->data), 200, [
            'Content-Type' => $logo->mime, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=604800', 'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function store(StoreSchoolLogoRequest $request): RedirectResponse
    {
        SchoolLogoService::store($request->file('logo'));

        return to_route('school.profile.index')->with('success', 'Logo sekolah berhasil disimpan.');
    }

    public function destroy(): RedirectResponse
    {
        SchoolLogoService::remove();

        return to_route('school.profile.index')->with('success', 'Logo sekolah berhasil dihapus.');
    }
}

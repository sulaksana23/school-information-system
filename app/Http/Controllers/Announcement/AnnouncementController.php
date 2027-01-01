<?php

namespace App\Http\Controllers\Announcement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Announcement\SaveAnnouncementRequest;
use App\Services\Announcement\AnnouncementService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('school/pages/SchoolAnnouncements', AnnouncementService::page());
    }

    public function store(SaveAnnouncementRequest $request): RedirectResponse
    {
        AnnouncementService::save(null, $request->validated(), $request->user()->id);

        return back()->with('success', 'Pengumuman disimpan.');
    }

    public function update(SaveAnnouncementRequest $request, int $id): RedirectResponse
    {
        AnnouncementService::save($id, $request->validated(), $request->user()->id);

        return back()->with('success', 'Pengumuman diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        AnnouncementService::remove($id);

        return back()->with('success', 'Pengumuman dihapus.');
    }
}

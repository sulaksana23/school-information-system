<?php

namespace App\Services\SchoolLogo;

use App\Models\SchoolLogo;
use App\Repositories\SchoolLogo\SchoolLogoRepository;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Itmm\EasyRepository\Service;

class SchoolLogoServiceImplement extends Service
{
    public function __construct(protected SchoolLogoRepository $mainRepository) {}

    public function logoOf(int $schoolId): SchoolLogo
    {
        return $this->mainRepository->forSchool($schoolId) ?? abort(404);
    }

    public function store(UploadedFile $file): void
    {
        $schoolId = TenantContext::active()->requireSchoolId();
        DB::transaction(fn () => $this->mainRepository->store($schoolId, (string) $file->getMimeType(), (string) $file->get()));
    }

    public function remove(): void
    {
        $schoolId = TenantContext::active()->requireSchoolId();
        DB::transaction(fn () => $this->mainRepository->remove($schoolId));
    }
}

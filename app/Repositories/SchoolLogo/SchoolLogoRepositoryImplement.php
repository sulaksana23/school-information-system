<?php

namespace App\Repositories\SchoolLogo;

use App\Models\School;
use App\Models\SchoolLogo;
use Itmm\EasyRepository\Implementations\Eloquent;

class SchoolLogoRepositoryImplement extends Eloquent implements SchoolLogoRepository
{
    public function __construct(protected SchoolLogo $model) {}

    public function forSchool(int $schoolId): ?SchoolLogo
    {
        return SchoolLogo::query()->find($schoolId);
    }

    public function store(int $schoolId, string $mime, string $contents): void
    {
        SchoolLogo::query()->updateOrCreate(['school_id' => $schoolId], ['mime' => $mime, 'data' => base64_encode($contents)]);
        School::query()->whereKey($schoolId)->update(['logo_updated_at' => now()]);
    }

    public function remove(int $schoolId): void
    {
        SchoolLogo::query()->whereKey($schoolId)->delete();
        School::query()->whereKey($schoolId)->update(['logo_updated_at' => null]);
    }
}

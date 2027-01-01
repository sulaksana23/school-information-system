<?php

namespace App\Repositories\SchoolLogo;

use App\Models\SchoolLogo;
use Itmm\EasyRepository\Repository;

interface SchoolLogoRepository extends Repository
{
    public function forSchool(int $schoolId): ?SchoolLogo;

    public function store(int $schoolId, string $mime, string $contents): void;

    public function remove(int $schoolId): void;
}

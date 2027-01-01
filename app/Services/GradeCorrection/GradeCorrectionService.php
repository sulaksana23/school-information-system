<?php

namespace App\Services\GradeCorrection;

use Illuminate\Support\Facades\Facade;

class GradeCorrectionService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return GradeCorrectionServiceImplement::class;
    }
}

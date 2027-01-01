<?php

namespace App\Services\Admission;

use Illuminate\Support\Facades\Facade;

class AdmissionService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AdmissionServiceImplement::class;
    }
}

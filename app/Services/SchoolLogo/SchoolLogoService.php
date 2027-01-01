<?php

namespace App\Services\SchoolLogo;

use Illuminate\Support\Facades\Facade;

class SchoolLogoService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SchoolLogoServiceImplement::class;
    }
}

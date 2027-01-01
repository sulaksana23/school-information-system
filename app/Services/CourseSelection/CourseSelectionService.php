<?php

namespace App\Services\CourseSelection;

use Illuminate\Support\Facades\Facade;

class CourseSelectionService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CourseSelectionServiceImplement::class;
    }
}

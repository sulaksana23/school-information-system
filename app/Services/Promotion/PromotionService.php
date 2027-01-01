<?php

namespace App\Services\Promotion;

use Illuminate\Support\Facades\Facade;

class PromotionService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PromotionServiceImplement::class;
    }
}

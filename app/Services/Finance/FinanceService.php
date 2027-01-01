<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\Facade;

class FinanceService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return FinanceServiceImplement::class;
    }
}

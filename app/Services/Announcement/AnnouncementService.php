<?php

namespace App\Services\Announcement;

use Illuminate\Support\Facades\Facade;

class AnnouncementService extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AnnouncementServiceImplement::class;
    }
}

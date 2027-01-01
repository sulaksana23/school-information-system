<?php

namespace App\Repositories\Announcement;

use App\Enums\AnnouncementAudience;
use App\Models\Announcement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface AnnouncementRepository extends Repository
{
    public function paginate(): LengthAwarePaginator;

    /**
     * @param  list<AnnouncementAudience>  $audiences
     * @return Collection<int, Announcement>
     */
    public function current(array $audiences, string $today, int $limit): Collection;

    public function save(?int $id, array $data, int $userId): void;

    public function remove(int $id): void;
}

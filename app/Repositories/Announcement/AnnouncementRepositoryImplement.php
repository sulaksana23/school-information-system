<?php

namespace App\Repositories\Announcement;

use App\Models\Announcement;
use App\Repositories\Concerns\RecordsAudit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Implementations\Eloquent;

class AnnouncementRepositoryImplement extends Eloquent implements AnnouncementRepository
{
    use RecordsAudit;

    public function __construct(protected Announcement $model) {}

    public function paginate(): LengthAwarePaginator
    {
        return Announcement::query()->with('author:id,name')->orderByDesc('starts_on')->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function current(array $audiences, string $today, int $limit): Collection
    {
        return Announcement::query()->whereIn('audience', $audiences)->whereDate('starts_on', '<=', $today)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->orderByDesc('is_pinned')->orderByDesc('starts_on')->orderByDesc('id')->limit($limit)->get();
    }

    public function save(?int $id, array $data, int $userId): void
    {
        $row = $id === null ? new Announcement(['created_by' => $userId]) : Announcement::query()->findOrFail($id);
        $old = $row->exists ? $this->snapshot($row) : null;
        $row->fill($data)->save();
        $this->audit('announcements', $row->id, $old, $this->snapshot($row));
    }

    public function remove(int $id): void
    {
        $row = Announcement::query()->findOrFail($id);
        $this->audit('announcements', $row->id, $this->snapshot($row), ['deleted' => 'Ya'], 'deleted');
        $row->delete();
    }

    private function snapshot(Announcement $row): array
    {
        return [
            'title' => $row->title, 'body' => $row->body, 'audience' => $row->audience->label(), 'starts_on' => $row->starts_on->format('Y-m-d'),
            'ends_on' => $row->ends_on?->format('Y-m-d'), 'is_pinned' => $row->is_pinned ? 'Ya' : 'Tidak',
        ];
    }
}

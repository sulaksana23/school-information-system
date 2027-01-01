<?php

namespace App\Services\Announcement;

use App\Enums\AnnouncementAudience;
use App\Models\Announcement;
use App\Repositories\Announcement\AnnouncementRepository;
use App\Services\Tenancy\TenantContext;
use App\Support\SchoolClock;
use Illuminate\Support\Facades\DB;
use Itmm\EasyRepository\Service;

class AnnouncementServiceImplement extends Service
{
    public function __construct(protected AnnouncementRepository $mainRepository) {}

    public function page(): array
    {
        $page = $this->mainRepository->paginate();
        $today = SchoolClock::today();

        return [
            'announcements' => collect($page->items())->map(fn (Announcement $row) => [
                ...$this->row($row), 'audience' => $row->audience->value, 'audience_label' => $row->audience->label(),
                'ends_on' => $row->ends_on?->format('Y-m-d'), 'author' => $row->author?->name,
                'state' => match (true) {
                    $row->starts_on->format('Y-m-d') > $today => 'scheduled',
                    $row->ends_on !== null && $row->ends_on->format('Y-m-d') < $today => 'ended',
                    default => 'active',
                },
            ])->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
            'audiences' => AnnouncementAudience::options(), 'today' => $today,
        ];
    }

    /** Pengumuman yang sedang berlaku untuk peran pengguna di sekolah aktif. */
    public function current(int $limit = 5): array
    {
        return $this->mainRepository->current(AnnouncementAudience::visibleTo(TenantContext::active()->role()), SchoolClock::today(), $limit)
            ->map($this->row(...))->all();
    }

    public function save(?int $id, array $data, int $userId): void
    {
        DB::transaction(fn () => $this->mainRepository->save($id, $data, $userId));
    }

    public function remove(int $id): void
    {
        DB::transaction(fn () => $this->mainRepository->remove($id));
    }

    private function row(Announcement $row): array
    {
        return ['id' => $row->id, 'title' => $row->title, 'body' => $row->body, 'starts_on' => $row->starts_on->format('Y-m-d'), 'is_pinned' => $row->is_pinned];
    }
}

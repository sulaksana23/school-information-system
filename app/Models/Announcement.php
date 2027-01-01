<?php

namespace App\Models;

use App\Enums\AnnouncementAudience;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengumuman sekolah untuk dasbor dan portal. */
#[Fillable(['title', 'body', 'audience', 'starts_on', 'ends_on', 'is_pinned', 'created_by'])]
class Announcement extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['audience' => AnnouncementAudience::class, 'starts_on' => 'date', 'ends_on' => 'date', 'is_pinned' => 'boolean'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

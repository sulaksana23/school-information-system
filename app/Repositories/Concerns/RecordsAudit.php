<?php

namespace App\Repositories\Concerns;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

trait RecordsAudit
{
    protected function audit(string $type, int $id, ?array $old, array $new, ?string $event = null): void
    {
        if ($old === $new) {
            return;
        }
        AuditLog::query()->create([
            'user_id' => Auth::id(), 'event' => $event ?? ($old === null ? 'created' : 'updated'),
            'auditable_type' => $type, 'auditable_id' => $id, 'old_values' => $old, 'new_values' => $new,
        ]);
    }
}

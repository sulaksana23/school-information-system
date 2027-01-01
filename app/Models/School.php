<?php

namespace App\Models;

use App\Enums\SchoolLevel;
use App\Enums\SchoolStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'npsn', 'level', 'status', 'accreditation', 'address', 'phone',
    'email', 'website', 'headmaster_name', 'founded_year', 'description',
    'grade_lock_after_days', 'city', 'headmaster_number',
])]
class School extends Model
{
    /** URL logo beserta versinya; null bila belum diunggah. */
    public function logoUrl(): ?string
    {
        return $this->logo_updated_at === null ? null
            : route('school-logo.show', ['id' => $this->id, 'v' => $this->logo_updated_at->timestamp], false);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    protected function casts(): array
    {
        return [
            'level' => SchoolLevel::class,
            'status' => SchoolStatus::class,
            'grade_lock_after_days' => 'integer',
            'logo_updated_at' => 'datetime',
        ];
    }
}

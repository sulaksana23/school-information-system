<?php

namespace App\Models;

use App\Enums\CourseSelectionStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kartu Rencana Studi (KRS) satu mahasiswa pada satu semester. */
#[Fillable(['student_enrollment_id', 'semester', 'status', 'note', 'submitted_at', 'reviewed_by', 'reviewed_at'])]
class CourseSelection extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['semester' => 'integer', 'status' => CourseSelectionStatus::class, 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CourseSelectionItem::class);
    }
}

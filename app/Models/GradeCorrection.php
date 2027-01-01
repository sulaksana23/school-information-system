<?php

namespace App\Models;

use App\Enums\GradeCorrectionStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permintaan guru untuk mengubah nilai yang sudah terkunci. */
#[Fillable(['school_class_id', 'academic_year_id', 'subject_id', 'semester', 'assessment_name', 'assessment_date', 'category', 'max_score',
    'changes', 'reason', 'status', 'review_note', 'requested_by', 'reviewed_by', 'reviewed_at'])]
class GradeCorrection extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'semester' => 'integer', 'assessment_date' => 'date', 'max_score' => 'decimal:2', 'changes' => 'array',
            'status' => GradeCorrectionStatus::class, 'reviewed_at' => 'datetime',
        ];
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

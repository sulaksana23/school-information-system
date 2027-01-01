<?php

namespace App\Models;

use App\Enums\AssessmentCategory;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['student_enrollment_id', 'subject_id', 'semester', 'assessment_name', 'category', 'assessment_date', 'score', 'max_score', 'note', 'recorded_by'])]
class Grade extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected $attributes = ['category' => 'task'];

    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'category' => AssessmentCategory::class,
            'assessment_date' => 'date',
            'score' => 'decimal:2',
            'max_score' => 'decimal:2',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

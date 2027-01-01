<?php

namespace App\Models;

use App\Enums\AttitudeGrade;
use App\Enums\ReportDecision;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Isian rapor satu siswa pada satu semester. Nilai dan kehadiran dihitung dari datanya sendiri. */
#[Fillable([
    'student_enrollment_id', 'semester', 'spiritual_attitude', 'social_attitude', 'homeroom_note',
    'extracurriculars', 'achievements', 'subject_notes', 'decision', 'issued_on', 'published_at', 'published_document', 'updated_by',
])]
class ReportCard extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'spiritual_attitude' => AttitudeGrade::class,
            'social_attitude' => AttitudeGrade::class,
            'extracurriculars' => 'array',
            'achievements' => 'array',
            'subject_notes' => 'array',
            'published_document' => 'array',
            'decision' => ReportDecision::class,
            'issued_on' => 'date',
            'published_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }
}

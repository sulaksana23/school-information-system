<?php

namespace App\Models;

use App\Enums\AdmissionStatus;
use App\Enums\StudentGender;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['school_id', 'admission_period_id', 'registration_number', 'name', 'nisn', 'gender', 'birth_date', 'previous_school',
    'study_program', 'guardian_name', 'phone', 'email', 'address', 'status', 'note', 'student_id'])]
class AdmissionApplication extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['status' => AdmissionStatus::class, 'gender' => StudentGender::class, 'birth_date' => 'date'];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AdmissionDocument::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AdmissionPeriod::class, 'admission_period_id');
    }
}

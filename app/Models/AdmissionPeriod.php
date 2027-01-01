<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Gelombang penerimaan siswa/mahasiswa baru. */
#[Fillable(['academic_year_id', 'name', 'opens_on', 'closes_on', 'quota', 'description', 'documents'])]
class AdmissionPeriod extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['opens_on' => 'date', 'closes_on' => 'date', 'quota' => 'integer', 'documents' => 'array'];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class);
    }
}

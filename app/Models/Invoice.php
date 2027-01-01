<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['student_id', 'academic_year_id', 'title', 'period', 'amount', 'due_on', 'active_key'])]
class Invoice extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected function casts(): array
    {
        return ['period' => 'date', 'due_on' => 'date', 'amount' => 'integer'];
    }

    public static function keyFor(int $studentId, string $title, ?string $period): string
    {
        return hash('sha256', $studentId.'|'.mb_strtolower(trim($title)).'|'.$period);
    }

    /** Siswa yang sudah diarsipkan tetap tampil di tagihannya. */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}

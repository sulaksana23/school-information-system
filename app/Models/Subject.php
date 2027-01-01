<?php

namespace App\Models;

use App\Enums\AssessmentCategory;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'description', 'subject_group', 'passing_score', 'credits', 'weight_task', 'weight_practice', 'weight_midterm', 'weight_final'])]
class Subject extends Model
{
    use BelongsToTenant;
    use HasFactory;

    protected function casts(): array
    {
        return ['passing_score' => 'float', 'credits' => 'integer', 'weight_task' => 'integer', 'weight_practice' => 'integer',
            'weight_midterm' => 'integer', 'weight_final' => 'integer'];
    }

    /** @return array<string, int>|null bobot per jenis asesmen; null = rata-rata biasa */
    public function assessmentWeights(): ?array
    {
        $weights = [];
        foreach (AssessmentCategory::cases() as $category) {
            $weights[$category->value] = (int) $this->getAttribute('weight_'.$category->value);
        }

        return array_sum($weights) === 0 ? null : $weights;
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }
}

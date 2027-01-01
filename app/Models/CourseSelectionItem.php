<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['course_selection_id', 'school_class_id', 'subject_id'])]
class CourseSelectionItem extends Model
{
    use BelongsToTenant;

    public function selection(): BelongsTo
    {
        return $this->belongsTo(CourseSelection::class, 'course_selection_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}

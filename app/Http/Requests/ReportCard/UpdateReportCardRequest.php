<?php

namespace App\Http\Requests\ReportCard;

use App\Enums\AttitudeGrade;
use App\Enums\ReportDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReportCardRequest extends FormRequest
{
    /** Hak atas kelas diperiksa ReportCardService (pengelola atau wali kelas). */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'semester' => ['required', 'integer', 'in:1,2'],
            'spiritual_attitude' => ['nullable', Rule::enum(AttitudeGrade::class)],
            'social_attitude' => ['nullable', Rule::enum(AttitudeGrade::class)],
            'homeroom_note' => ['nullable', 'string', 'max:1000'],
            'extracurriculars' => ['present', 'array', 'max:10'],
            'extracurriculars.*.name' => ['required', 'string', 'max:100'],
            'extracurriculars.*.grade' => ['nullable', 'string', 'max:30'],
            'extracurriculars.*.note' => ['nullable', 'string', 'max:255'],
            'achievements' => ['present', 'array', 'max:10'],
            'achievements.*' => ['required', 'string', 'max:255'],
            'subject_notes' => ['present', 'array', 'max:60'],
            'subject_notes.*' => ['nullable', 'string', 'max:500'],
            'decision' => ['nullable', Rule::enum(ReportDecision::class)],
            'issued_on' => ['nullable', 'date'],
        ];
    }
}

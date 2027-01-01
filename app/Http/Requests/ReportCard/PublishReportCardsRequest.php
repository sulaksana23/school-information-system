<?php

namespace App\Http\Requests\ReportCard;

use Illuminate\Foundation\Http\FormRequest;

class PublishReportCardsRequest extends FormRequest
{
    /** Hak atas kelas diperiksa ReportCardService (pengelola atau wali kelas). */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'school_class_id' => ['required', 'integer', 'min:1'],
            'semester' => ['required', 'integer', 'in:1,2'],
            // Kosong = seluruh kelas.
            'enrollment_id' => ['nullable', 'integer', 'min:1'],
            'published' => ['required', 'boolean'],
        ];
    }
}

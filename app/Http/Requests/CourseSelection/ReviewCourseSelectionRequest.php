<?php

namespace App\Http\Requests\CourseSelection;

use Illuminate\Foundation\Http\FormRequest;

class ReviewCourseSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'semester' => ['required', 'integer', 'in:1,2'],
            'status' => ['required', 'in:approved,returned'],
            'note' => ['nullable', 'required_if:status,returned', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['note.required_if' => 'Tulis alasan pengembalian supaya mahasiswa tahu yang perlu diperbaiki.'];
    }
}

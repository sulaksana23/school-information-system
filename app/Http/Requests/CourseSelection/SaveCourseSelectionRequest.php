<?php

namespace App\Http\Requests\CourseSelection;

use Illuminate\Foundation\Http\FormRequest;

class SaveCourseSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'courses' => ['required', 'array', 'min:1', 'max:30'],
            'courses.*' => ['required', 'string', 'regex:/^\d+-\d+$/'],
            'submit' => ['sometimes', 'boolean'],
            'semester' => ['sometimes', 'integer', 'in:1,2'],
        ];
    }

    public function messages(): array
    {
        return ['courses.required' => 'Pilih minimal satu mata kuliah.'];
    }
}

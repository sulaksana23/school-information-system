<?php

namespace App\Http\Requests\GradeCorrection;

use Illuminate\Foundation\Http\FormRequest;

class ReviewGradeCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'in:approved,rejected'],
            'note' => ['nullable', 'required_if:status,rejected', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['note' => 'catatan'];
    }

    public function messages(): array
    {
        return ['note.required_if' => 'Tulis alasan penolakan supaya guru tahu yang perlu diperbaiki.'];
    }
}

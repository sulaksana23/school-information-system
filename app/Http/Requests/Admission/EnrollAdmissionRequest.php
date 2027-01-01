<?php

namespace App\Http\Requests\Admission;

use App\Services\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EnrollAdmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_number' => ['required', 'string', 'max:40', Rule::unique('students', 'student_number')
                ->where('school_id', TenantContext::active()->schoolId())->whereNull('deleted_at')],
            'school_class_id' => ['nullable', 'integer', Rule::exists('school_classes', 'id')->where('school_id', TenantContext::active()->schoolId())],
        ];
    }
}

<?php

namespace App\Http\Requests\Admission;

use App\Enums\AdmissionDocumentType;
use App\Services\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAdmissionPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', TenantContext::active()->schoolId())],
            'opens_on' => ['required', 'date_format:Y-m-d'],
            'closes_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:opens_on'],
            'quota' => ['nullable', 'integer', 'between:1,100000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['distinct', Rule::enum(AdmissionDocumentType::class)],
        ];
    }
}

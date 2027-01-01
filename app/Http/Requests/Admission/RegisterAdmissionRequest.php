<?php

namespace App\Http\Requests\Admission;

use App\Support\SchoolClock;
use Illuminate\Foundation\Http\FormRequest;

class RegisterAdmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nisn' => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'gender' => ['required', 'in:male,female'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1950-01-01', 'before:'.SchoolClock::today()],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'study_program' => ['nullable', 'string', 'max:100'],
            'guardian_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[\d+()\s-]{8,}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:2000'],
            ...UploadAdmissionDocumentsRequest::documentRules(),
            'consent' => ['accepted'],
            // Jebakan bot: kolom tersembunyi yang tidak pernah diisi manusia.
            'website' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return UploadAdmissionDocumentsRequest::documentNames();
    }
}

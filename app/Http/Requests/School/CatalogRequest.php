<?php

namespace App\Http\Requests\School;

use App\Services\Tenancy\TenantContext;
use App\Support\SchoolClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CatalogRequest extends FormRequest
{
    private const WEIGHTS = ['weight_task', 'weight_practice', 'weight_midterm', 'weight_final'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('id');
        $schoolId = TenantContext::active()->schoolId();

        return match ($this->route('section')) {
            'students' => [
                'student_number' => ['required', 'string', 'max:40', Rule::unique('students')->ignore($id)->where('school_id', $schoolId)->whereNull('deleted_at')],
                'nisn' => ['nullable', 'string', 'max:20', Rule::unique('students')->ignore($id)->where('school_id', $schoolId)->whereNull('deleted_at')],
                'user_id' => ['nullable', 'integer', Rule::exists('school_memberships', 'user_id')->where('school_id', $schoolId), Rule::unique('students', 'user_id')->ignore($id)->where('school_id', $schoolId)->whereNull('deleted_at')],
                'name' => ['required', 'string', 'max:255'],
                'gender' => ['required', Rule::in(['male', 'female'])],
                'birth_date' => ['nullable', 'date', 'before_or_equal:'.SchoolClock::today()],
                'phone' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:2000'],
                'status' => ['required', Rule::in(['active', 'graduated', 'transferred', 'inactive'])],
            ],
            'teachers' => [
                'user_id' => ['nullable', 'integer', Rule::exists('school_memberships', 'user_id')->where('school_id', $schoolId)->where('role', 'teacher'), Rule::unique('teachers', 'user_id')->ignore($id)->where('school_id', $schoolId)->whereNull('deleted_at')],
                'employee_number' => ['required', 'string', 'max:40', Rule::unique('teachers', 'employee_number')->ignore($id)->where('school_id', $schoolId)->whereNull('deleted_at')],
                'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:2000'],
                'status' => ['required', Rule::in(['active', 'inactive'])],
            ],
            'classes' => [
                'name' => ['required', 'string', 'max:80'], 'grade_level' => ['required', 'integer', 'between:'.implode(',', TenantContext::active()->school()?->level?->gradeRange() ?? [1, 12])],
                'section' => ['required', 'string', 'max:20'], 'study_program' => ['nullable', 'string', 'max:120'],
                'homeroom_teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')->where('school_id', $schoolId)->whereNull('deleted_at')],
            ],
            'subjects' => [
                'code' => ['required', 'string', 'max:30', Rule::unique('subjects')->ignore($id)->where('school_id', $schoolId)],
                'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
                'subject_group' => ['nullable', 'string', 'max:80'],
                'passing_score' => ['nullable', 'numeric', 'between:1,99'], 'credits' => ['nullable', 'integer', 'between:1,24'],
                ...array_fill_keys(self::WEIGHTS, ['nullable', 'integer', 'between:0,100']),
            ],
            'academic-years' => [
                'name' => ['required', 'string', 'max:20', Rule::unique('academic_years')->ignore($id)->where('school_id', $schoolId)],
                'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
                'second_semester_starts_at' => ['nullable', 'date', 'after:starts_at', 'before:ends_at'],
                'is_active' => ['required', 'boolean'],
            ],
            default => [],
        };
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $total = array_sum(array_map(fn (string $key) => (int) $this->input($key), self::WEIGHTS));
            if ($this->route('section') === 'subjects' && $total !== 0 && $total !== 100) {
                $validator->errors()->add('weight_final', "Jumlah bobot harus 100%, sekarang {$total}%. Kosongkan semuanya untuk memakai rata-rata biasa.");
            }
        }];
    }
}

<?php

namespace App\Http\Requests\Promotion;

use Illuminate\Foundation\Http\FormRequest;

class StorePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Kepemilikan data diperiksa PromotionService lewat kueri ber-scope sekolah. */
    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'school_class_id' => ['required', 'integer', 'min:1'],
            'target_year_id' => ['nullable', 'integer', 'min:1'],
            'students' => ['required', 'array', 'min:1', 'max:200'],
            'students.*.enrollment_id' => ['required', 'integer', 'distinct'],
            'students.*.action' => ['required', 'in:move,graduate'],
            'students.*.school_class_id' => ['nullable', 'required_if:students.*.action,move', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'students.required' => 'Pilih tindakan untuk minimal satu siswa.',
            'students.*.school_class_id.required_if' => 'Pilih kelas tujuan untuk setiap siswa yang naik atau tinggal kelas.',
        ];
    }
}

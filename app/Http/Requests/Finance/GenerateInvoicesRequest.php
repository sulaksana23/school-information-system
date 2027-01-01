<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;

class GenerateInvoicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'school_class_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'between:1,1000000000'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            // 0 = sekali bayar; 1-12 = tagihan bulanan berurutan mulai bulan jatuh tempo.
            'months' => ['nullable', 'integer', 'between:0,12'],
        ];
    }
}

<?php

namespace App\Http\Requests\School;

use Illuminate\Foundation\Http\FormRequest;

class ImportStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'extensions:csv,txt,xlsx', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Pilih berkas Excel atau CSV yang akan diimpor.',
            'file.mimes' => 'Berkas harus berformat Excel (.xlsx) atau CSV.',
            'file.extensions' => 'Berkas harus berekstensi .xlsx, .csv, atau .txt.',
            'file.max' => 'Ukuran berkas maksimal 2 MB.',
        ];
    }
}

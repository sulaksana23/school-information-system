<?php

namespace App\Http\Requests\SchoolLogo;

use Illuminate\Foundation\Http\FormRequest;

class StoreSchoolLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // SVG sengaja ditolak: berkasnya dapat memuat skrip.
        return ['logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'dimensions:min_width=64,min_height=64,max_width=3000,max_height=3000', 'max:512']];
    }

    public function messages(): array
    {
        return [
            'logo.mimes' => 'Logo harus berupa PNG, JPG, atau WebP.',
            'logo.dimensions' => 'Ukuran logo minimal 64 × 64 dan maksimal 3000 × 3000 piksel.',
            'logo.max' => 'Ukuran berkas logo maksimal 512 KB.',
        ];
    }
}

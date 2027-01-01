<?php

namespace App\Http\Requests\Admission;

use App\Enums\AdmissionDocumentType;
use Illuminate\Foundation\Http\FormRequest;

class UploadAdmissionDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'registration_number' => ['required', 'string', 'max:20'],
            'birth_date' => ['required', 'date_format:Y-m-d'],
            ...self::documentRules(),
        ];
    }

    /** @return array<string, list<string>> */
    public static function documentRules(): array
    {
        $types = array_column(AdmissionDocumentType::cases(), 'value');

        return [
            'documents' => ['nullable', 'array:'.implode(',', $types)],
            ...array_fill_keys(array_map(fn (string $type) => "documents.{$type}", $types), ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:3072']),
        ];
    }

    /** @return array<string, string> */
    public static function documentNames(): array
    {
        return collect(AdmissionDocumentType::cases())->mapWithKeys(fn ($type) => ["documents.{$type->value}" => mb_strtolower($type->label())])->all();
    }

    public function attributes(): array
    {
        return self::documentNames();
    }
}

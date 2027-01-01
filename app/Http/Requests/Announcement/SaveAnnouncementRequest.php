<?php

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementAudience;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', Rule::enum(AnnouncementAudience::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'is_pinned' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'judul', 'body' => 'isi pengumuman', 'audience' => 'penerima', 'starts_on' => 'tanggal tayang', 'ends_on' => 'tanggal berakhir'];
    }
}

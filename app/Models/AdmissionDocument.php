<?php

namespace App\Models;

use App\Enums\AdmissionDocumentType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Berkas pendaftar di disk privat; isinya data pribadi, jadi tidak pernah punya URL publik. */
#[Fillable(['school_id', 'admission_application_id', 'type', 'path', 'mime', 'size'])]
class AdmissionDocument extends Model
{
    use BelongsToTenant;

    public const DISK = 'local';

    public const FOLDER = 'admission-documents';

    protected function casts(): array
    {
        return ['type' => AdmissionDocumentType::class, 'size' => 'integer'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }
}

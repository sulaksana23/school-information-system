<?php

namespace App\Http\Requests\GradeCorrection;

use App\Http\Requests\School\StoreGradesRequest;

class StoreGradeCorrectionRequest extends StoreGradesRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    public function attributes(): array
    {
        return ['reason' => 'alasan koreksi'];
    }
}

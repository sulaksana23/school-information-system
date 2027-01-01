<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invoice_id', 'receipt_sequence', 'amount', 'paid_on', 'method', 'note', 'received_by', 'voided_at', 'void_reason'])]
class Payment extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'receipt_sequence' => 'integer', 'paid_on' => 'date', 'method' => PaymentMethod::class, 'voided_at' => 'datetime'];
    }

    public function receiptNumber(): string
    {
        return sprintf('KW-%06d', $this->receipt_sequence);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

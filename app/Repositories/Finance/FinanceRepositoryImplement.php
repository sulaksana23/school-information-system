<?php

namespace App\Repositories\Finance;

use App\Models\AcademicYear;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Repositories\Concerns\RecordsAudit;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Implementations\Eloquent;

class FinanceRepositoryImplement extends Eloquent implements FinanceRepository
{
    use RecordsAudit;

    private const PAID = '(select coalesce(sum(payments.amount), 0) from payments where payments.invoice_id = invoices.id and payments.voided_at is null)';

    public function __construct(protected Invoice $model) {}

    public function paginate(array $filters, string $today): LengthAwarePaginator
    {
        return $this->listing($filters, $today)->paginate(25)->withQueryString();
    }

    public function matching(array $filters, string $today): Collection
    {
        return $this->listing($filters, $today)->get();
    }

    public function totals(array $filters, string $today): array
    {
        $row = $this->filtered($filters, $today)->toBase()
            ->selectRaw('coalesce(sum(amount), 0) as billed, coalesce(sum('.self::PAID.'), 0) as paid,
                coalesce(sum(case when due_on < ? then amount - '.self::PAID.' else 0 end), 0) as overdue', [$today])->first();

        return ['billed' => (int) $row->billed, 'paid' => (int) $row->paid, 'overdue' => (int) $row->overdue];
    }

    public function years(): Collection
    {
        return AcademicYear::query()->orderByDesc('starts_at')->get();
    }

    public function classOptions(): array
    {
        return SchoolClass::query()->orderBy('grade_level')->orderBy('section')->get()
            ->map(fn (SchoolClass $row) => ['value' => $row->id, 'label' => $row->name])->all();
    }

    public function activeStudentIds(int $yearId, ?int $classId): array
    {
        return StudentEnrollment::query()->whereHas('student')->where('academic_year_id', $yearId)->where('status', 'active')
            ->when($classId, fn (Builder $query) => $query->where('school_class_id', $classId))
            ->pluck('student_id')->map(fn ($id) => (int) $id)->all();
    }

    public function createInvoices(array $studentIds, int $yearId, string $title, int $amount, array $periods): int
    {
        $created = 0;
        foreach ($studentIds as $studentId) {
            foreach ($periods as $period) {
                $invoice = Invoice::query()->firstOrCreate(['active_key' => Invoice::keyFor($studentId, $title, $period['period'])], [
                    'student_id' => $studentId, 'academic_year_id' => $yearId, 'title' => $title, 'amount' => $amount, ...$period,
                ]);
                if ($invoice->wasRecentlyCreated) {
                    $this->audit('invoices', $invoice->id, null, $this->snapshot($invoice));
                    $created++;
                }
            }
        }

        return $created;
    }

    public function invoice(int $id): ?Invoice
    {
        return Invoice::query()->with(['student', 'academicYear', 'payments' => fn ($query) => $query->with('receiver:id,name')->latest('id')])
            ->select('invoices.*')->selectRaw(self::PAID.' as paid')->find($id);
    }

    public function lockInvoice(int $id): ?Invoice
    {
        Invoice::query()->whereKey($id)->lockForUpdate()->first();

        return $this->invoice($id);
    }

    public function updateInvoice(Invoice $invoice, int $amount, string $dueOn): void
    {
        $old = $this->snapshot($invoice);
        Invoice::query()->findOrFail($invoice->id)->update(['amount' => $amount, 'due_on' => $dueOn]);
        $this->audit('invoices', $invoice->id, $old, $this->snapshot(Invoice::query()->findOrFail($invoice->id)));
    }

    public function deleteInvoice(Invoice $invoice): void
    {
        $record = Invoice::query()->findOrFail($invoice->id);
        $old = $this->snapshot($record);
        $record->update(['active_key' => null]);
        $record->delete();
        $this->audit('invoices', $record->id, $old, ['deleted' => 'Ya'], 'deleted');
    }

    public function recordPayment(Invoice $invoice, array $data, int $userId): Payment
    {
        // Baris sekolah dikunci supaya nomor kuitansi berurutan tanpa celah ganda.
        School::query()->whereKey(TenantContext::active()->requireSchoolId())->lockForUpdate()->first();
        $payment = Payment::query()->create([
            'invoice_id' => $invoice->id, 'receipt_sequence' => ((int) Payment::query()->max('receipt_sequence')) + 1,
            'amount' => $data['amount'], 'paid_on' => $data['paid_on'], 'method' => $data['method'],
            'note' => $data['note'] ?? null, 'received_by' => $userId,
        ]);
        $this->audit('payments', $payment->id, null, $this->paymentSnapshot($payment));

        return $payment;
    }

    public function payment(int $id): ?Payment
    {
        return Payment::query()->with(['invoice.student', 'invoice.academicYear', 'receiver:id,name'])->find($id);
    }

    public function voidPayment(Payment $payment, string $reason): void
    {
        $old = $this->paymentSnapshot($payment);
        $payment->update(['voided_at' => now(), 'void_reason' => $reason]);
        $this->audit('payments', $payment->id, $old, $this->paymentSnapshot($payment));
    }

    public function forStudentUser(int $userId): Collection
    {
        return Invoice::query()->with(['payments' => fn ($query) => $query->whereNull('voided_at')->orderBy('id')])
            ->whereHas('student', fn (Builder $query) => $query->whereNull('students.deleted_at')->where('user_id', $userId))
            ->select('invoices.*')->selectRaw(self::PAID.' as paid')->orderBy('due_on')->orderBy('id')->get();
    }

    private function listing(array $filters, string $today): Builder
    {
        return $this->filtered($filters, $today)->with(['student', 'academicYear'])
            ->select('invoices.*')->selectRaw(self::PAID.' as paid')
            ->orderByRaw('case when invoices.amount > '.self::PAID.' then 0 else 1 end')->orderBy('due_on')->orderBy('invoices.id');
    }

    private function filtered(array $filters, string $today): Builder
    {
        $term = trim((string) ($filters['search'] ?? ''));

        return Invoice::query()
            ->when($filters['academic_year_id'] ?? null, fn (Builder $query, $yearId) => $query->where('academic_year_id', $yearId))
            ->when($filters['school_class_id'] ?? null, fn (Builder $query, $classId) => $query->whereHas('student.enrollments', fn (Builder $inner) => $inner
                ->where('school_class_id', $classId)->whereColumn('student_enrollments.academic_year_id', 'invoices.academic_year_id')))
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $outer) => $outer->where('title', 'like', $like)
                    ->orWhereHas('student', fn (Builder $inner) => $inner->where(fn (Builder $name) => $name->where('name', 'like', $like)->orWhere('student_number', 'like', $like))));
            })
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => match ($status) {
                'paid' => $query->whereRaw(self::PAID.' >= amount'),
                'overdue' => $query->whereRaw(self::PAID.' < amount')->where('due_on', '<', $today),
                'partial' => $query->whereRaw(self::PAID.' > 0 and '.self::PAID.' < amount')->where('due_on', '>=', $today),
                default => $query->whereRaw(self::PAID.' = 0')->where('due_on', '>=', $today),
            });
    }

    private function snapshot(Invoice $invoice): array
    {
        return ['title' => $invoice->title, 'period' => $invoice->period?->format('Y-m'), 'amount' => $invoice->amount, 'due_on' => $invoice->due_on->format('Y-m-d')];
    }

    private function paymentSnapshot(Payment $payment): array
    {
        return [
            'receipt' => $payment->receiptNumber(), 'amount' => $payment->amount, 'paid_on' => $payment->paid_on->format('Y-m-d'),
            'method' => $payment->method->label(), 'note' => $payment->note, 'void_reason' => $payment->void_reason,
        ];
    }
}

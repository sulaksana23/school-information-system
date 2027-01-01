<?php

namespace App\Repositories\Finance;

use App\Models\AcademicYear;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Itmm\EasyRepository\Repository;

interface FinanceRepository extends Repository
{
    /** @param array{academic_year_id: int|null, school_class_id: int|null, status: string|null, search: string|null} $filters */
    public function paginate(array $filters, string $today): LengthAwarePaginator;

    /** @return Collection<int, Invoice> */
    public function matching(array $filters, string $today): Collection;

    /** @return array{billed: int, paid: int, overdue: int} */
    public function totals(array $filters, string $today): array;

    /** @return Collection<int, AcademicYear> */
    public function years(): Collection;

    /** @return list<array{value: int, label: string}> */
    public function classOptions(): array;

    /** @return list<int> */
    public function activeStudentIds(int $yearId, ?int $classId): array;

    /**
     * Buat tagihan yang belum ada; yang sudah ada dilewati.
     *
     * @param  list<int>  $studentIds
     * @param  list<array{period: string|null, due_on: string}>  $periods
     */
    public function createInvoices(array $studentIds, int $yearId, string $title, int $amount, array $periods): int;

    public function invoice(int $id): ?Invoice;

    /** Kunci tagihan supaya dua pembayaran bersamaan tidak melebihi sisanya. */
    public function lockInvoice(int $id): ?Invoice;

    public function updateInvoice(Invoice $invoice, int $amount, string $dueOn): void;

    public function deleteInvoice(Invoice $invoice): void;

    public function recordPayment(Invoice $invoice, array $data, int $userId): Payment;

    public function payment(int $id): ?Payment;

    public function voidPayment(Payment $payment, string $reason): void;

    /** @return Collection<int, Invoice> */
    public function forStudentUser(int $userId): Collection;
}

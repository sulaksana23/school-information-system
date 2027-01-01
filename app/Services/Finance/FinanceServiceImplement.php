<?php

namespace App\Services\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Repositories\Finance\FinanceRepository;
use App\Repositories\ReportCard\ReportCardRepository;
use App\Support\SchoolClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Itmm\EasyRepository\Service;

/** Tagihan (SPP dan lainnya) serta pencatatan pembayarannya. Uang disimpan sebagai rupiah utuh. */
class FinanceServiceImplement extends Service
{
    public function __construct(
        protected FinanceRepository $mainRepository,
        protected ReportCardRepository $reportCards,
    ) {}

    public function page(array $filters): array
    {
        $years = $this->mainRepository->years();
        $filters = $this->normalizeFilters($filters);
        $today = SchoolClock::today();
        $page = $this->mainRepository->paginate($filters, $today);

        return [
            'invoices' => collect($page->items())->map(fn (Invoice $row) => $this->row($row, $today))->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
            'totals' => $this->mainRepository->totals($filters, $today),
            'filters' => $filters,
            'years' => $years->map(fn ($row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'active_year' => $years->firstWhere('is_active', true)?->id,
            'classes' => $this->mainRepository->classOptions(),
            'statuses' => InvoiceStatus::options(),
            'today' => $today,
        ];
    }

    /** @return array{created: int, skipped: int} */
    public function generate(array $data): array
    {
        $year = $this->mainRepository->years()->firstWhere('id', (int) $data['academic_year_id']) ?? abort(404);
        $classId = isset($data['school_class_id']) ? (int) $data['school_class_id'] : null;
        $students = $this->mainRepository->activeStudentIds($year->id, $classId);
        if ($students === []) {
            throw ValidationException::withMessages(['school_class_id' => 'Tidak ada siswa aktif pada pilihan ini. Atur penempatan siswa dulu.']);
        }

        $due = CarbonImmutable::parse($data['due_on']);
        $months = (int) ($data['months'] ?? 0);
        $periods = $months === 0
            ? [['period' => null, 'due_on' => $due->format('Y-m-d')]]
            : array_map(function (int $offset) use ($due) {
                // Tanggal 31 jatuh ke hari terakhir pada bulan yang lebih pendek.
                $date = $due->addMonthsNoOverflow($offset);

                return ['period' => $date->startOfMonth()->format('Y-m-d'), 'due_on' => $date->format('Y-m-d')];
            }, range(0, $months - 1));
        if (count($students) * count($periods) > 5000) {
            throw ValidationException::withMessages(['school_class_id' => 'Terlalu banyak tagihan sekaligus. Buat per kelas.']);
        }

        $created = DB::transaction(fn () => $this->mainRepository->createInvoices($students, $year->id, trim($data['title']), (int) $data['amount'], $periods));

        return ['created' => $created, 'skipped' => count($students) * count($periods) - $created];
    }

    public function show(int $id): array
    {
        $invoice = $this->mainRepository->invoice($id) ?? abort(404);
        $today = SchoolClock::today();

        return [
            'invoice' => $this->row($invoice, $today), 'methods' => PaymentMethod::options(), 'today' => $today,
            'payments' => $invoice->payments->map(fn (Payment $row) => [
                ...$this->paymentRow($row), 'received_by' => $row->receiver?->name,
                'voided_at' => SchoolClock::display($row->voided_at), 'void_reason' => $row->void_reason,
            ])->all(),
        ];
    }

    public function revise(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $invoice = $this->mainRepository->lockInvoice($id) ?? abort(404);
            if ((int) $data['amount'] < (int) $invoice->paid) {
                throw ValidationException::withMessages(['amount' => 'Jumlah tagihan tidak boleh kurang dari yang sudah dibayar.']);
            }
            $this->mainRepository->updateInvoice($invoice, (int) $data['amount'], $data['due_on']);
        });
    }

    public function cancel(int $id): void
    {
        DB::transaction(function () use ($id) {
            $invoice = $this->mainRepository->lockInvoice($id) ?? abort(404);
            if ((int) $invoice->paid > 0) {
                throw ValidationException::withMessages(['record' => 'Tagihan yang sudah dibayar tidak bisa dihapus. Batalkan pembayarannya dulu.']);
            }
            $this->mainRepository->deleteInvoice($invoice);
        });
    }

    public function pay(int $id, array $data, int $userId): Payment
    {
        return DB::transaction(function () use ($id, $data, $userId) {
            $invoice = $this->mainRepository->lockInvoice($id) ?? abort(404);
            $remaining = $invoice->amount - (int) $invoice->paid;
            if ($remaining <= 0) {
                throw ValidationException::withMessages(['amount' => 'Tagihan ini sudah lunas.']);
            }
            if ((int) $data['amount'] > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Jumlah melebihi sisa tagihan (Rp '.number_format($remaining, 0, ',', '.').').']);
            }

            return $this->mainRepository->recordPayment($invoice, $data, $userId);
        });
    }

    /** @return int id tagihan dari pembayaran itu */
    public function voidPayment(int $paymentId, string $reason): int
    {
        return DB::transaction(function () use ($paymentId, $reason) {
            $payment = $this->mainRepository->payment($paymentId) ?? abort(404);
            if ($payment->voided_at !== null) {
                throw ValidationException::withMessages(['record' => 'Pembayaran ini sudah dibatalkan.']);
            }
            $this->mainRepository->voidPayment($payment, $reason);

            return $payment->invoice_id;
        });
    }

    public function receipt(int $paymentId): array
    {
        return $this->receiptDocument($this->mainRepository->payment($paymentId) ?? abort(404));
    }

    /** Kuitansi untuk siswa/wali: hanya miliknya dan yang masih sah. */
    public function receiptForPortal(int $paymentId, int $userId): array
    {
        $payment = $this->mainRepository->payment($paymentId);
        $student = $payment?->invoice->student;
        abort_if($payment === null || $payment->voided_at !== null || $student->trashed() || $student->user_id !== $userId, 404);

        return $this->receiptDocument($payment);
    }

    /** @return list<array<string, mixed>> */
    public function forPortal(int $userId): array
    {
        $today = SchoolClock::today();

        return $this->mainRepository->forStudentUser($userId)->map(fn (Invoice $row) => [
            ...$this->amounts($row, $today),
            'payments' => $row->payments->map(fn (Payment $payment) => $this->paymentRow($payment))->all(),
        ])->all();
    }

    /** @return list<list<string|int|null>> baris pertama adalah judul kolom */
    public function exportRows(array $filters): array
    {
        $today = SchoolClock::today();
        $rows = $this->mainRepository->matching($this->normalizeFilters($filters), $today);

        return [
            ['NIS', 'Nama', 'Tahun ajaran', 'Tagihan', 'Bulan', 'Jatuh tempo', 'Jumlah', 'Dibayar', 'Sisa', 'Status'],
            ...$rows->map(function (Invoice $invoice) use ($today) {
                $row = $this->row($invoice, $today);

                return [$row['student_number'], $row['student_name'], $row['year_name'], $row['title'], $row['period'],
                    $row['due_on'], $row['amount'], $row['paid'], $row['remaining'], $row['status_label']];
            })->all(),
        ];
    }

    private function normalizeFilters(array $filters): array
    {
        return [
            'academic_year_id' => isset($filters['academic_year_id']) ? (int) $filters['academic_year_id'] : null,
            'school_class_id' => isset($filters['school_class_id']) ? (int) $filters['school_class_id'] : null,
            'status' => $filters['status'] ?? null, 'search' => $filters['search'] ?? null,
        ];
    }

    private function row(Invoice $invoice, string $today): array
    {
        return [
            ...$this->amounts($invoice, $today),
            'student_name' => $invoice->student->name, 'student_number' => $invoice->student->student_number, 'year_name' => $invoice->academicYear->name,
        ];
    }

    private function amounts(Invoice $invoice, string $today): array
    {
        $paid = (int) $invoice->paid;
        $dueOn = $invoice->due_on->format('Y-m-d');
        $status = InvoiceStatus::resolve($invoice->amount, $paid, $dueOn, $today);

        return [
            'id' => $invoice->id, 'title' => $invoice->title, 'period' => $invoice->period?->format('Y-m'), 'due_on' => $dueOn,
            'amount' => $invoice->amount, 'paid' => $paid, 'remaining' => max(0, $invoice->amount - $paid),
            'status' => $status->value, 'status_label' => $status->label(),
        ];
    }

    private function paymentRow(Payment $payment): array
    {
        return [
            'id' => $payment->id, 'receipt_number' => $payment->receiptNumber(), 'amount' => $payment->amount,
            'paid_on' => $payment->paid_on->format('Y-m-d'), 'method_label' => $payment->method->label(), 'note' => $payment->note,
        ];
    }

    private function receiptDocument(Payment $payment): array
    {
        $invoice = $payment->invoice;

        return [
            'school' => $this->reportCards->schoolProfile(), 'payment' => $this->paymentRow($payment),
            'received_by' => $payment->receiver?->name, 'voided' => $payment->voided_at !== null,
            'invoice' => ['title' => $invoice->title, 'period' => $invoice->period?->format('Y-m'), 'amount' => $invoice->amount, 'year_name' => $invoice->academicYear->name],
            'student' => ['name' => $invoice->student->name, 'student_number' => $invoice->student->student_number],
        ];
    }
}

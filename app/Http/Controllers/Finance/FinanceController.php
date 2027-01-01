<?php

namespace App\Http\Controllers\Finance;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\GenerateInvoicesRequest;
use App\Http\Requests\Finance\StorePaymentRequest;
use App\Http\Requests\Finance\UpdateInvoiceRequest;
use App\Http\Requests\Finance\VoidPaymentRequest;
use App\Services\Finance\FinanceService;
use App\Support\SchoolClock;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('school/pages/SchoolInvoices', FinanceService::page($this->filters($request)));
    }

    public function export(Request $request): StreamedResponse
    {
        return Spreadsheet::download(FinanceService::exportRows($this->filters($request)), 'tagihan-'.SchoolClock::today().'.xlsx');
    }

    public function store(GenerateInvoicesRequest $request): RedirectResponse
    {
        $result = FinanceService::generate($request->validated());
        $skipped = $result['skipped'] > 0 ? " {$result['skipped']} sudah ada sebelumnya, jadi dilewati." : '';

        return to_route('school.invoices.index')->with('success', "{$result['created']} tagihan dibuat.{$skipped}");
    }

    public function show(int $id): Response
    {
        return Inertia::render('school/pages/SchoolInvoice', FinanceService::show($id));
    }

    public function update(UpdateInvoiceRequest $request, int $id): RedirectResponse
    {
        FinanceService::revise($id, $request->validated());

        return to_route('school.invoices.show', $id)->with('success', 'Tagihan diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        FinanceService::cancel($id);

        return to_route('school.invoices.index')->with('success', 'Tagihan dihapus.');
    }

    public function pay(StorePaymentRequest $request, int $id): RedirectResponse
    {
        $payment = FinanceService::pay($id, $request->validated(), $request->user()->id);

        return to_route('school.invoices.show', $id)->with('success', "Pembayaran dicatat dengan kuitansi {$payment->receiptNumber()}.");
    }

    public function void(VoidPaymentRequest $request, int $id): RedirectResponse
    {
        return to_route('school.invoices.show', FinanceService::voidPayment($id, $request->validated()['reason']))
            ->with('success', 'Pembayaran dibatalkan.');
    }

    public function receipt(int $id): Response
    {
        return Inertia::render('school/pages/SchoolReceiptPrint', FinanceService::receipt($id));
    }

    public function portalReceipt(Request $request, int $id): Response
    {
        return Inertia::render('school/pages/SchoolReceiptPrint', FinanceService::receiptForPortal($id, $request->user()->id));
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'min:1'],
            'school_class_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}

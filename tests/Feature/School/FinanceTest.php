<?php

namespace Tests\Feature\School;

use App\Enums\SchoolRole;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\School;
use App\Support\Spreadsheet;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function generate(array $data, array $extra = [])
    {
        return $this->post(route('school.invoices.store'), [
            'academic_year_id' => $data['year']->id, 'school_class_id' => $data['class']->id, 'title' => 'SPP', 'amount' => 250000,
            'due_on' => '2026-08-31', 'months' => 3, ...$extra,
        ]);
    }

    private function first(School $school): Invoice
    {
        return $this->inSchool($school, fn () => Invoice::query()->orderBy('id')->firstOrFail());
    }

    private function pay(Invoice $invoice, int $amount)
    {
        return $this->post(route('school.invoices.pay', $invoice->id), ['amount' => $amount, 'paid_on' => '2026-08-10', 'method' => 'cash']);
    }

    public function test_monthly_invoices_are_created_once_per_student(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->generate($data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invoices', 6);
        // 31 Agustus -> 30 September, bukan 1 Oktober.
        $this->assertDatabaseHas('invoices', ['period' => '2026-09-01 00:00:00', 'due_on' => '2026-09-30 00:00:00']);
        $this->generate($data, ['months' => 4])->assertSessionHas('success', '2 tagihan dibuat. 6 sudah ada sebelumnya, jadi dilewati.');
        $this->assertDatabaseCount('invoices', 8);
    }

    public function test_payments_cannot_exceed_the_bill_and_receipts_are_numbered(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->generate($data);
        $invoice = $this->first($school);
        $this->pay($invoice, 100000)->assertSessionHasNoErrors();
        $this->pay($invoice, 200000)->assertSessionHasErrors('amount');
        $this->pay($invoice, 150000)->assertSessionHasNoErrors();
        $this->pay($invoice, 1)->assertSessionHasErrors('amount');
        $this->get(route('school.invoices.show', $invoice->id))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('invoice.status', 'paid')->where('invoice.remaining', 0)->where('payments.0.receipt_number', 'KW-000002'));
        $this->get(route('school.invoices.index', ['status' => 'paid']))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('invoices', 1)->where('totals.paid', 250000));
    }

    public function test_voided_payment_is_kept_with_its_reason(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->generate($data);
        $invoice = $this->first($school);
        $this->pay($invoice, 250000);
        $this->delete(route('school.invoices.destroy', $invoice->id))->assertSessionHasErrors('record');
        $payment = $this->inSchool($school, fn () => Payment::query()->sole());
        $this->post(route('school.payments.void', $payment->id), [])->assertSessionHasErrors('reason');
        $this->post(route('school.payments.void', $payment->id), ['reason' => 'Salah siswa'])->assertSessionHasNoErrors();
        $this->post(route('school.payments.void', $payment->id), ['reason' => 'Lagi'])->assertSessionHasErrors('record');
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'void_reason' => 'Salah siswa']);
        $this->delete(route('school.invoices.destroy', $invoice->id))->assertSessionHasNoErrors();
        $this->generate($data)->assertSessionHas('success', '1 tagihan dibuat. 5 sudah ada sebelumnya, jadi dilewati.');
    }

    public function test_bill_cannot_drop_below_what_was_paid(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->generate($data);
        $invoice = $this->first($school);
        $this->pay($invoice, 200000);
        $update = fn (int $amount) => $this->put(route('school.invoices.update', $invoice->id), ['amount' => $amount, 'due_on' => '2026-09-05']);
        $update(150000)->assertSessionHasErrors('amount');
        $update(200000)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'amount' => 200000]);
    }

    public function test_guardian_sees_only_the_linked_students_bills(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $guardian = $this->memberOf($school, SchoolRole::GUARDIAN);
        $this->inSchool($school, fn () => $data['students'][0]->update(['user_id' => $guardian->id]));
        $this->actingAs($this->memberOf($school));
        $this->generate($data, ['months' => 0]);
        $ids = $this->inSchool($school, fn () => Invoice::query()->pluck('id', 'student_id'));
        foreach ($data['students'] as $student) {
            $this->post(route('school.invoices.pay', $ids[$student->id]), ['amount' => 50000, 'paid_on' => '2026-08-10', 'method' => 'transfer']);
        }
        $payments = $this->inSchool($school, fn () => Payment::query()->pluck('id', 'invoice_id'));
        $this->actingAs($guardian);
        $this->get(route('portal.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('invoices', 1)->where('invoices.0.paid', 50000));
        $this->get(route('portal.receipt', $payments[$ids[$data['students'][0]->id]]))->assertOk();
        $this->get(route('portal.receipt', $payments[$ids[$data['students'][1]->id]]))->assertNotFound();
        $this->get(route('school.invoices.index'))->assertForbidden();
    }

    public function test_other_schools_are_isolated_and_export_is_a_real_workbook(): void
    {
        $school = $this->newSchool();
        $data = $this->seedAcademic($school);
        $this->actingAs($this->memberOf($school));
        $this->generate($data, ['months' => 0]);
        $response = $this->get(route('school.invoices.export'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $response->streamedContent());
        $rows = array_values(iterator_to_array(Spreadsheet::read($path)));
        unlink($path);
        $this->assertCount(3, $rows);
        $this->assertSame(['S-1', 'Andi'], array_slice($rows[1], 0, 2));
        $invoice = $this->first($school);
        $this->actingAs($this->memberOf($this->newSchool()));
        $this->get(route('school.invoices.show', $invoice->id))->assertNotFound();
        $this->pay($invoice, 1000)->assertNotFound();
        $this->generate($data)->assertNotFound();
    }
}

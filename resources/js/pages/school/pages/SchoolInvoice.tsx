import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { ArrowLeft, Ban, Pencil, Printer, Trash2, Wallet } from "lucide-react";
import { useState } from "react";
import { ConfirmDialog, Panel, SchoolField, SchoolPage, type SelectOption } from "@/components/common/SchoolShared";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { monthLabel, rupiah } from "@/lib/money";
import { useSchoolTerms } from "@/lib/school-terms";
import { FormDialog } from "@/pages/school/components/FormDialog";
import { INVOICE_BADGE, type Invoice, type Payment } from "@/types/school/finance";

type PaymentRow = Payment & { received_by: string | null; voided_at: string | null; void_reason: string | null };
type Props = { invoice: Invoice; payments: PaymentRow[]; methods: SelectOption[]; today: string };

export default function SchoolInvoice({ invoice, payments, methods, today }: Props) {
    const t = useSchoolTerms();
    const [dialog, setDialog] = useState<"pay" | "edit" | "delete" | null>(null);
    const [voiding, setVoiding] = useState<PaymentRow | null>(null);
    const [deleting, setDeleting] = useState(false);
    const payment = useForm({ amount: "", paid_on: today, method: "cash", note: "" });
    const edit = useForm({ amount: String(invoice.amount), due_on: invoice.due_on });
    const cancel = useForm({ reason: "" });
    const close = () => setDialog(null);
    const openPayment = () => { payment.clearErrors(); payment.setData({ amount: String(invoice.remaining), paid_on: today, method: "cash", note: "" }); setDialog("pay"); };

    return (
        <SchoolPage title={`${invoice.title}${invoice.period ? ` ${monthLabel(invoice.period)}` : ""}`} description={`${invoice.student_name} · ${t("NIS")} ${invoice.student_number} · ${invoice.year_name}`}
            actions={<>
                <Button type="button" variant="outline" onClick={() => router.get(route("school.invoices.index"))}><ArrowLeft aria-hidden="true" />Daftar tagihan</Button>
                {invoice.remaining > 0 && <Button type="button" onClick={openPayment}><Wallet aria-hidden="true" />Catat pembayaran</Button>}
            </>}
        >
            <Panel title="Rincian" actions={<>
                <Button type="button" variant="outline" size="sm" onClick={() => setDialog("edit")}><Pencil aria-hidden="true" />Ubah</Button>
                {invoice.paid === 0 && <Button type="button" variant="outline" size="sm" onClick={() => setDialog("delete")}><Trash2 aria-hidden="true" />Hapus</Button>}
            </>}>
                <dl className="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-5">
                    {[["Jumlah", rupiah(invoice.amount)], ["Dibayar", rupiah(invoice.paid)], ["Sisa", rupiah(invoice.remaining)], ["Jatuh tempo", invoice.due_on]].map(([label, value]) => (
                        <div key={label}><dt className="text-muted-foreground">{label}</dt><dd className="mt-0.5 font-semibold tabular-nums">{value}</dd></div>
                    ))}
                    <div><dt className="text-muted-foreground">Status</dt><dd className="mt-0.5"><Badge variant={INVOICE_BADGE[invoice.status]}>{invoice.status_label}</Badge></dd></div>
                </dl>
            </Panel>
            <Panel title="Pembayaran" description="Pembayaran yang salah dibatalkan dengan alasan, tidak dihapus.">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Kuitansi</TableHead><TableHead>Tanggal</TableHead><TableHead className="text-right">Jumlah</TableHead>
                            <TableHead>Cara bayar</TableHead><TableHead>Penerima</TableHead><TableHead>Keterangan</TableHead><TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {payments.length === 0 && <TableRow><TableCell colSpan={7} className="py-10 text-center text-muted-foreground">Belum ada pembayaran.</TableCell></TableRow>}
                        {payments.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell className="font-medium tabular-nums">{row.receipt_number}</TableCell>
                                <TableCell className="tabular-nums">{row.paid_on}</TableCell>
                                <TableCell className={`text-right tabular-nums ${row.voided_at ? "text-muted-foreground line-through" : ""}`}>{rupiah(row.amount)}</TableCell>
                                <TableCell>{row.method_label}</TableCell>
                                <TableCell>{row.received_by ?? "—"}</TableCell>
                                <TableCell>{row.voided_at ? `Dibatalkan: ${row.void_reason}` : row.note ?? "—"}</TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <a className={buttonVariants({ variant: "ghost", size: "sm" })} href={route("school.payments.receipt", row.id)}><Printer aria-hidden="true" />Kuitansi</a>
                                        {!row.voided_at && <Button type="button" variant="ghost" size="sm" onClick={() => { cancel.reset(); cancel.clearErrors(); setVoiding(row); }}><Ban aria-hidden="true" />Batalkan</Button>}
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </Panel>

            <FormDialog open={dialog === "pay"} onClose={close} title="Catat pembayaran" description={`Sisa tagihan ${rupiah(invoice.remaining)}.`} submitLabel="Simpan pembayaran" busy={payment.processing}
                onSubmit={() => payment.post(route("school.invoices.pay", invoice.id), { preserveScroll: true, onSuccess: close })}>
                <SchoolField field={{ name: "amount", label: "Jumlah (Rp)", type: "number", required: true }} value={payment.data.amount} error={payment.errors.amount} onChange={(value) => payment.setData("amount", String(value))} />
                <SchoolField field={{ name: "paid_on", label: "Tanggal bayar", type: "date", required: true }} value={payment.data.paid_on} error={payment.errors.paid_on} onChange={(value) => payment.setData("paid_on", String(value))} />
                <SchoolField field={{ name: "method", label: "Cara bayar", type: "select", options: methods }} value={payment.data.method} error={payment.errors.method} onChange={(value) => payment.setData("method", String(value))} />
                <SchoolField field={{ name: "note", label: "Catatan", type: "text" }} value={payment.data.note} error={payment.errors.note} onChange={(value) => payment.setData("note", String(value))} />
            </FormDialog>
            <FormDialog open={dialog === "edit"} onClose={close} title="Ubah tagihan" submitLabel="Simpan" busy={edit.processing}
                onSubmit={() => edit.put(route("school.invoices.update", invoice.id), { preserveScroll: true, onSuccess: close })}>
                <SchoolField field={{ name: "edit_amount", label: "Jumlah (Rp)", type: "number", required: true }} value={edit.data.amount} error={edit.errors.amount} onChange={(value) => edit.setData("amount", String(value))} />
                <SchoolField field={{ name: "edit_due_on", label: "Jatuh tempo", type: "date", required: true }} value={edit.data.due_on} error={edit.errors.due_on} onChange={(value) => edit.setData("due_on", String(value))} />
            </FormDialog>
            <FormDialog open={voiding !== null} onClose={() => setVoiding(null)} title={`Batalkan ${voiding?.receipt_number ?? ""}?`} description="Sisa tagihan bertambah kembali sebesar pembayaran ini." submitLabel="Batalkan pembayaran" busy={cancel.processing}
                onSubmit={() => voiding && cancel.post(route("school.payments.void", voiding.id), { preserveScroll: true, onSuccess: () => setVoiding(null) })}>
                <div className="sm:col-span-2"><SchoolField field={{ name: "reason", label: "Alasan", type: "text", required: true }} value={cancel.data.reason} error={cancel.errors.reason} onChange={(value) => cancel.setData("reason", String(value))} /></div>
            </FormDialog>
            <ConfirmDialog open={dialog === "delete"} onOpenChange={(open) => !open && close()} title="Hapus tagihan ini?" description={`${invoice.title} untuk ${invoice.student_name} akan dihapus.`} busy={deleting}
                onConfirm={() => router.delete(route("school.invoices.destroy", invoice.id), { onStart: () => setDeleting(true), onFinish: () => { setDeleting(false); close(); } })} />
        </SchoolPage>
    );
}

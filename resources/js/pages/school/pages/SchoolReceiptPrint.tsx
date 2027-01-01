import type { ReactNode } from "react";
import { monthLabel, rupiah } from "@/lib/money";
import { Letterhead, longDate, PrintPage, Sheet, Signature, TABLE } from "@/pages/school/components/PrintSheet";
import type { Receipt } from "@/types/school/finance";

export default function SchoolReceiptPrint({ school, payment, received_by, voided, invoice, student }: Receipt) {
    const rows: [string, string][] = [
        ["Nomor kuitansi", payment.receipt_number],
        ["Diterima dari", `${student.name} (${school.level === "pt" ? "NIM" : "NIS"} ${student.student_number})`],
        ["Untuk pembayaran", [invoice.title, invoice.period && monthLabel(invoice.period), invoice.year_name].filter(Boolean).join(" · ")],
        ["Jumlah tagihan", rupiah(invoice.amount)],
        ["Cara bayar", payment.method_label],
        ...(payment.note ? [["Catatan", payment.note] as [string, string]] : []),
    ];
    return (
        <PrintPage title={`Kuitansi ${payment.receipt_number} ${student.name}`}>
            <Sheet>
                <Letterhead school={school} title="Kuitansi Pembayaran" />
                {voided && <p className="mb-3 border-2 border-black py-1 text-center text-base font-bold">DIBATALKAN</p>}
                <table className={TABLE}>
                    <tbody>
                        {rows.map(([label, value]) => <tr key={label}><th scope="row" className="w-44 text-left font-normal">{label}</th><td>{value}</td></tr>)}
                        <tr><th scope="row" className="text-left">Jumlah dibayar</th><td className="text-sm font-bold">{rupiah(payment.amount)}</td></tr>
                    </tbody>
                </table>
                <div className="mt-6 grid break-inside-avoid grid-cols-2 gap-4">
                    <div />
                    <Signature heading={`${school.city ? `${school.city}, ` : ""}${longDate(payment.paid_on)}\nPenerima`} name={received_by} />
                </div>
            </Sheet>
        </PrintPage>
    );
}

SchoolReceiptPrint.layout = (page: ReactNode) => <>{page}</>;

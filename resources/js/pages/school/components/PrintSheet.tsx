import { Head } from "@inertiajs/react";
import { Printer, X } from "lucide-react";
import type { ReactNode } from "react";
import { Button } from "@/components/ui/button";
import type { ReportSchool } from "@/types/school/report-card";

const DATE_FORMAT = new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });

export const longDate = (value: string | null) => (value ? DATE_FORMAT.format(new Date(`${value}T00:00:00Z`)) : "—");
export const decimal = (value: number | null, digits = 2) =>
    value === null ? "—" : value.toLocaleString("id-ID", { minimumFractionDigits: digits, maximumFractionDigits: digits });
/** Nilai akhir: bilangan bulat tanpa desimal, selain itu dua angka. */
export const score = (value: number | null) => decimal(value, value !== null && Number.isInteger(value) ? 0 : 2);

const PRINT_CSS = `
@page { size: A4 portrait; margin: 14mm; }
@media print { html, body { background: #fff !important; } }
`;

/** Halaman cetak tanpa menu: bilah tombol di layar, lembar A4 saat dicetak. */
export function PrintPage({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="min-h-screen bg-neutral-200 pb-10 text-black print:min-h-0 print:bg-white print:pb-0">
            <Head title={title} />
            <style>{PRINT_CSS}</style>
            <div className="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border-b border-border bg-card px-4 py-3 text-foreground print:hidden">
                <div>
                    <h1 className="text-sm font-semibold">{title}</h1>
                    <p className="text-xs text-muted-foreground">Untuk menyimpan PDF, tekan Cetak lalu pilih tujuan “Simpan sebagai PDF”.</p>
                </div>
                <div className="flex gap-2">
                    <Button type="button" variant="outline" onClick={() => (window.history.length > 1 ? window.history.back() : window.close())}>
                        <X aria-hidden="true" />
                        Tutup
                    </Button>
                    <Button type="button" onClick={() => window.print()}>
                        <Printer aria-hidden="true" />
                        Cetak
                    </Button>
                </div>
            </div>
            {children}
        </div>
    );
}

export function Sheet({ children }: { children: ReactNode }) {
    return (
        <article className="mx-auto mt-6 w-[210mm] max-w-full break-after-page bg-white p-[14mm] text-[11px] leading-snug shadow-sm last:break-after-auto print:mt-0 print:w-auto print:p-0 print:pr-px print:shadow-none">
            {children}
        </article>
    );
}

export function Letterhead({ school, title }: { school: ReportSchool; title: string }) {
    const contact = [school.phone && `Telp. ${school.phone}`, school.email, school.website].filter(Boolean).join(" · ");
    return (
        <header>
            <div className="relative flex min-h-16 flex-col justify-center border-b-2 border-black px-20 pb-2 text-center">
                {school.logo_url && <img src={school.logo_url} alt="" className="absolute left-0 top-0 size-16 object-contain" />}
                <p className="text-base font-bold uppercase">{school.name}</p>
                {school.address && <p>{[school.address, school.city].filter(Boolean).join(", ")}</p>}
                {contact && <p>{contact}</p>}
                {school.npsn && <p>{school.level === "pt" ? "Kode PT" : "NPSN"}: {school.npsn}</p>}
            </div>
            <h2 className="my-3 text-center text-sm font-bold uppercase">{title}</h2>
        </header>
    );
}

export function Identity({ rows }: { rows: [string, string | null][] }) {
    return (
        <dl className="mb-3 grid grid-cols-2 gap-x-6 gap-y-0.5">
            {rows.map(([label, value]) => (
                <div key={label} className="grid grid-cols-[32mm_1fr]">
                    <dt>{label}</dt>
                    <dd>: {value ?? "—"}</dd>
                </div>
            ))}
        </dl>
    );
}

export function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="mt-3 break-inside-avoid">
            <h3 className="mb-1 font-bold">{title}</h3>
            {children}
        </section>
    );
}

export const TABLE = "w-full border-collapse [&_td]:border [&_td]:border-black [&_td]:px-1.5 [&_td]:py-1 [&_td]:align-top [&_th]:border [&_th]:border-black [&_th]:bg-neutral-100 [&_th]:px-1.5 [&_th]:py-1 [&_tr]:break-inside-avoid";

export function Signature({ heading, name, number, numberLabel = "NIP" }: {
    heading: string; name?: string | null; number?: string | null; numberLabel?: string;
}) {
    return (
        <div className="text-center">
            <p className="whitespace-pre-line">{heading}</p>
            <div className="h-16" />
            <p className="mx-auto min-h-4 w-44 border-b border-black font-semibold">{name}</p>
            <p className="min-h-4">{number ? `${numberLabel}. ${number}` : ""}</p>
        </div>
    );
}

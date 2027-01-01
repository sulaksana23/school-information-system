import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { AlertTriangle, Download, Eye, Plus, Search, Wallet, WalletCards } from "lucide-react";
import { useState, type FormEvent } from "react";
import { type PaginationMeta, Panel, SchoolField, SchoolPage, type SelectOption, ServerPagination } from "@/components/common/SchoolShared";
import { StatCard } from "@/components/common/stat-card";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { monthLabel, rupiah } from "@/lib/money";
import { useSchoolTerms } from "@/lib/school-terms";
import { FormDialog } from "@/pages/school/components/FormDialog";
import { INVOICE_BADGE, type Invoice } from "@/types/school/finance";

type Filters = { academic_year_id: number | null; school_class_id: number | null; status: string | null; search: string | null };
type Props = {
    invoices: Invoice[]; pagination: PaginationMeta; totals: { billed: number; paid: number; overdue: number }; filters: Filters;
    years: SelectOption[]; classes: SelectOption[]; statuses: SelectOption[]; active_year: number | null; today: string;
};

const MONTHS: SelectOption[] = [{ value: "0", label: "Sekali bayar" }, ...Array.from({ length: 12 }, (_, index) => ({ value: String(index + 1), label: `Bulanan, ${index + 1} bulan` }))];

export default function SchoolInvoices(props: Props) {
    const t = useSchoolTerms();
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState(props.filters.search ?? "");
    const clean = (filters: Partial<Record<keyof Filters | "page", string | number | null>>) =>
        Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== null && value !== "")) as Record<string, string | number>;
    const visit = (patch: Partial<Record<keyof Filters | "page", string | number | null>>) =>
        router.get(route("school.invoices.index"), clean({ ...props.filters, ...patch }), { preserveState: true, preserveScroll: true, replace: true });
    const form = useForm({
        academic_year_id: String(props.filters.academic_year_id ?? props.active_year ?? props.years[0]?.value ?? ""), school_class_id: String(props.filters.school_class_id ?? ""),
        title: "SPP", amount: "", due_on: `${props.today.slice(0, 8)}10`, months: "1",
    });
    const field = (name: keyof typeof form.data) => ({ value: form.data[name], error: form.errors[name], onChange: (value: string | number | boolean) => form.setData(name, String(value)) });
    const submitSearch = (event: FormEvent) => { event.preventDefault(); visit({ search }); };

    return (
        <SchoolPage title="Tagihan & Pembayaran" description="Buat tagihan SPP atau biaya lain, lalu catat pembayarannya."
            actions={<>
                <a className={buttonVariants({ variant: "outline" })} href={route("school.invoices.export", clean(props.filters))}><Download aria-hidden="true" />Excel</a>
                <Button type="button" onClick={() => setCreating(true)}><Plus aria-hidden="true" />Buat tagihan</Button>
            </>}
        >
            <div className="grid gap-3 sm:grid-cols-3">
                <StatCard title="Ditagih (Rp)" value={props.totals.billed} icon={WalletCards} tone="neutral" subtitle="Sesuai filter" />
                <StatCard title="Sudah dibayar (Rp)" value={props.totals.paid} icon={Wallet} tone="success" subtitle="Sesuai filter" />
                <StatCard title="Tunggakan (Rp)" value={props.totals.overdue} icon={AlertTriangle} tone="destructive" subtitle="Lewat jatuh tempo" />
            </div>
            <Panel title="Daftar tagihan" description={`${props.pagination.total} tagihan.`}>
                <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <SchoolField field={{ name: "filter_year", label: "Tahun ajaran", type: "select", options: props.years, emptyLabel: "Semua tahun" }} value={props.filters.academic_year_id} onChange={(value) => visit({ academic_year_id: String(value) })} />
                    <SchoolField field={{ name: "filter_class", label: "Kelas", type: "select", options: props.classes, emptyLabel: "Semua kelas" }} value={props.filters.school_class_id} onChange={(value) => visit({ school_class_id: String(value) })} />
                    <SchoolField field={{ name: "filter_status", label: "Status", type: "select", options: props.statuses, emptyLabel: "Semua status" }} value={props.filters.status} onChange={(value) => visit({ status: String(value) })} />
                    <form onSubmit={submitSearch} className="flex items-end gap-2">
                        <div className="min-w-0 flex-1"><SchoolField field={{ name: "search", label: "Cari nama, NIS, atau tagihan", type: "text" }} value={search} onChange={(value) => setSearch(String(value))} /></div>
                        <Button type="submit" variant="outline" size="icon" aria-label="Cari"><Search aria-hidden="true" /></Button>
                    </form>
                </div>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t("Nama siswa")}</TableHead>
                            <TableHead>Tagihan</TableHead>
                            <TableHead>Jatuh tempo</TableHead>
                            <TableHead className="text-right">Jumlah</TableHead>
                            <TableHead className="text-right">Sisa</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {props.invoices.length === 0 && (
                            <TableRow><TableCell colSpan={7} className="py-10 text-center text-muted-foreground">Belum ada tagihan pada filter ini.</TableCell></TableRow>
                        )}
                        {props.invoices.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell><span className="font-medium">{row.student_name}</span><span className="block text-xs tabular-nums text-muted-foreground">{row.student_number}</span></TableCell>
                                <TableCell>{row.title}<span className="block text-xs text-muted-foreground">{row.period ? monthLabel(row.period) : row.year_name}</span></TableCell>
                                <TableCell className="tabular-nums">{row.due_on}</TableCell>
                                <TableCell className="text-right tabular-nums">{rupiah(row.amount)}</TableCell>
                                <TableCell className="text-right tabular-nums">{rupiah(row.remaining)}</TableCell>
                                <TableCell><Badge variant={INVOICE_BADGE[row.status]}>{row.status_label}</Badge></TableCell>
                                <TableCell className="text-right"><Button type="button" variant="ghost" size="sm" onClick={() => router.get(route("school.invoices.show", row.id))}><Eye aria-hidden="true" />Buka</Button></TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                <ServerPagination meta={props.pagination} onPageChange={(page) => visit({ page })} />
            </Panel>
            <FormDialog open={creating} onClose={() => setCreating(false)} title="Buat tagihan" submitLabel="Buat tagihan" busy={form.processing}
                description={t("Satu tagihan dibuat untuk setiap siswa aktif. Tagihan yang sudah ada tidak dibuat dua kali.")}
                onSubmit={() => form.post(route("school.invoices.store"), { onSuccess: () => { setCreating(false); form.reset("amount"); } })}>
                <SchoolField field={{ name: "academic_year_id", label: "Tahun ajaran", type: "select", options: props.years }} {...field("academic_year_id")} />
                <SchoolField field={{ name: "school_class_id", label: "Kelas", type: "select", options: props.classes, emptyLabel: "Semua kelas" }} {...field("school_class_id")} />
                <SchoolField field={{ name: "title", label: "Nama tagihan", type: "text", required: true }} {...field("title")} />
                <SchoolField field={{ name: "amount", label: "Jumlah per tagihan (Rp)", type: "number", required: true }} {...field("amount")} />
                <SchoolField field={{ name: "months", label: "Jenis", type: "select", options: MONTHS }} {...field("months")} />
                <SchoolField field={{ name: "due_on", label: "Jatuh tempo pertama", type: "date", required: true }} {...field("due_on")} />
            </FormDialog>
        </SchoolPage>
    );
}

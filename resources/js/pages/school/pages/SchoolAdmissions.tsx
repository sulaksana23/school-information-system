import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { Download, ExternalLink, Eye, FileText, Pencil, Plus, Search, Trash2, UserPlus } from "lucide-react";
import { useState, type FormEvent } from "react";
import { ConfirmDialog, type PaginationMeta, Panel, SchoolField, SchoolPage, type SelectOption, ServerPagination } from "@/components/common/SchoolShared";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { useSchoolTerms } from "@/lib/school-terms";
import { FormDialog } from "@/pages/school/components/FormDialog";

type Status = "submitted" | "verified" | "accepted" | "rejected" | "enrolled";
type Period = {
    id: number; name: string; academic_year_id: number; year_name: string; opens_on: string; closes_on: string; quota: number | null;
    description: string | null; applications_count: number; is_open: boolean; documents: string[];
};
type Application = {
    id: number; registration_number: string; period: string; name: string; nisn: string | null; gender_label: string; birth_date: string;
    previous_school: string | null; study_program: string | null; guardian_name: string; phone: string; email: string | null; address: string;
    status: Status; status_label: string; note: string | null; registered_at: string | null;
    documents: { id: number; type: string; label: string; size: number }[]; missing_documents: string[];
};
type Filters = { admission_period_id: number | null; status: string | null; search: string | null };
type Props = {
    periods: Period[]; applications: Application[]; pagination: PaginationMeta; counts: Partial<Record<Status, number>>; filters: Filters;
    statuses: { value: Status; label: string }[]; document_types: { value: string; label: string }[]; years: SelectOption[]; classes: SelectOption[];
};

const BADGE: Record<Status, "outline" | "info-outline" | "success-outline" | "destructive-outline" | "primary-outline"> = {
    submitted: "outline", verified: "info-outline", accepted: "success-outline", rejected: "destructive-outline", enrolled: "primary-outline",
};
const EMPTY_PERIOD = { name: "", academic_year_id: "", opens_on: "", closes_on: "", quota: "", description: "", documents: [] as string[] };

export default function SchoolAdmissions(props: Props) {
    const t = useSchoolTerms();
    const [search, setSearch] = useState(props.filters.search ?? "");
    const [periodId, setPeriodId] = useState<number | "new" | null>(null);
    const [openId, setOpenId] = useState<number | null>(null);
    const [enrolling, setEnrolling] = useState(false);
    const [removing, setRemoving] = useState<{ url: string; title: string; text: string } | null>(null);
    const [busy, setBusy] = useState(false);
    const period = useForm(EMPTY_PERIOD);
    const decision = useForm({ status: "", note: "" });
    const enroll = useForm({ student_number: "", school_class_id: "" });
    const current = props.applications.find((row) => row.id === openId) ?? null;

    const clean = (filters: Partial<Record<keyof Filters | "page", string | number | null>>) =>
        Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== null && value !== "")) as Record<string, string | number>;
    const visit = (patch: Partial<Record<keyof Filters | "page", string | number | null>>) =>
        router.get(route("school.admissions.index"), clean({ ...props.filters, ...patch }), { preserveState: true, preserveScroll: true, replace: true });
    const editPeriod = (row: Period | null) => {
        period.clearErrors();
        period.setData(row === null ? { ...EMPTY_PERIOD, academic_year_id: String(props.years[0]?.value ?? "") } : {
            name: row.name, academic_year_id: String(row.academic_year_id), opens_on: row.opens_on, closes_on: row.closes_on,
            quota: row.quota === null ? "" : String(row.quota), description: row.description ?? "", documents: row.documents,
        });
        setPeriodId(row?.id ?? "new");
    };
    const savePeriod = () => {
        const options = { preserveScroll: true, onSuccess: () => setPeriodId(null) };
        if (periodId === "new") period.post(route("school.admissions.periods.store"), options);
        else if (periodId !== null) period.put(route("school.admissions.periods.update", periodId), options);
    };
    const open = (row: Application) => {
        decision.clearErrors();
        decision.setData({ status: row.status, note: row.note ?? "" });
        setOpenId(row.id);
    };
    const field = (name: Exclude<keyof typeof EMPTY_PERIOD, "documents">) => ({ value: period.data[name], error: period.errors[name], onChange: (value: string | number | boolean) => period.setData(name, String(value)) });
    const remove = () => removing && router.delete(removing.url, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRemoving(null); } });

    return (
        <SchoolPage title="Pendaftaran Siswa Baru" description="Buka gelombang pendaftaran, periksa pendaftar, lalu jadikan siswa."
            actions={<>
                <a className={buttonVariants({ variant: "outline" })} href={route("admission.index")} target="_blank" rel="noreferrer"><ExternalLink aria-hidden="true" />Halaman pendaftaran</a>
                <Button type="button" onClick={() => editPeriod(null)}><Plus aria-hidden="true" />Gelombang baru</Button>
            </>}
        >
            <Panel title="Gelombang pendaftaran" description="Formulir publik otomatis terbuka dan tertutup sesuai tanggalnya.">
                {props.periods.length === 0 ? <p className="py-6 text-center text-sm text-muted-foreground">Belum ada gelombang. Buat satu supaya formulir publik terbuka.</p> : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {props.periods.map((row) => (
                            <li key={row.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-3 text-sm">
                                <div className="min-w-0">
                                    <p className="flex flex-wrap items-center gap-2 font-medium">{row.name}<Badge variant={row.is_open ? "success-outline" : "outline"}>{row.is_open ? "Dibuka" : "Ditutup"}</Badge></p>
                                    <p className="mt-1 text-muted-foreground">{row.year_name} · {row.opens_on} s.d. {row.closes_on}</p>
                                    <p className="text-muted-foreground">{row.applications_count} pendaftar{row.quota === null ? "" : ` · kuota ${row.quota}`}</p>
                                </div>
                                <div className="flex gap-1">
                                    <Button type="button" variant="ghost" size="icon" aria-label={`Ubah ${row.name}`} onClick={() => editPeriod(row)}><Pencil aria-hidden="true" /></Button>
                                    {row.applications_count === 0 && <Button type="button" variant="ghost" size="icon" aria-label={`Hapus ${row.name}`}
                                        onClick={() => setRemoving({ url: route("school.admissions.periods.destroy", row.id), title: `Hapus ${row.name}?`, text: "Gelombang ini belum memiliki pendaftar." })}><Trash2 aria-hidden="true" /></Button>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <Panel title="Pendaftar" description={props.statuses.map((item) => `${item.label} ${props.counts[item.value] ?? 0}`).join(" · ")}
                actions={<a className={buttonVariants({ variant: "outline", size: "sm" })} href={route("school.admissions.export", clean(props.filters))}><Download aria-hidden="true" />Excel</a>}>
                <div className="mb-4 grid gap-4 sm:grid-cols-3">
                    <SchoolField field={{ name: "filter_period", label: "Gelombang", type: "select", options: props.periods.map((row) => ({ value: row.id, label: row.name })), emptyLabel: "Semua gelombang" }} value={props.filters.admission_period_id} onChange={(value) => visit({ admission_period_id: String(value) })} />
                    <SchoolField field={{ name: "filter_status", label: "Status", type: "select", options: props.statuses, emptyLabel: "Semua status" }} value={props.filters.status} onChange={(value) => visit({ status: String(value) })} />
                    <form className="flex items-end gap-2" onSubmit={(event: FormEvent) => { event.preventDefault(); visit({ search }); }}>
                        <div className="min-w-0 flex-1"><SchoolField field={{ name: "search", label: "Cari nama atau nomor", type: "text" }} value={search} onChange={(value) => setSearch(String(value))} /></div>
                        <Button type="submit" variant="outline" size="icon" aria-label="Cari"><Search aria-hidden="true" /></Button>
                    </form>
                </div>
                <Table>
                    <TableHeader><TableRow>
                        <TableHead>Nomor</TableHead><TableHead>Nama</TableHead><TableHead>Asal sekolah</TableHead><TableHead>Telepon</TableHead><TableHead>Status</TableHead><TableHead className="text-right">Aksi</TableHead>
                    </TableRow></TableHeader>
                    <TableBody>
                        {props.applications.length === 0 && <TableRow><TableCell colSpan={6} className="py-10 text-center text-muted-foreground">Belum ada pendaftar pada filter ini.</TableCell></TableRow>}
                        {props.applications.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell className="tabular-nums text-muted-foreground">{row.registration_number}</TableCell>
                                <TableCell><span className="font-medium">{row.name}</span><span className="block text-xs text-muted-foreground">{row.study_program ?? row.period}</span></TableCell>
                                <TableCell>{row.previous_school ?? "—"}</TableCell>
                                <TableCell className="tabular-nums">{row.phone}</TableCell>
                                <TableCell><Badge variant={BADGE[row.status]}>{row.status_label}</Badge></TableCell>
                                <TableCell className="text-right"><Button type="button" variant="ghost" size="sm" onClick={() => open(row)}><Eye aria-hidden="true" />Periksa</Button></TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                <ServerPagination meta={props.pagination} onPageChange={(page) => visit({ page })} />
            </Panel>

            <FormDialog open={periodId !== null} onClose={() => setPeriodId(null)} title={periodId === "new" ? "Gelombang baru" : "Ubah gelombang"} submitLabel="Simpan" busy={period.processing} onSubmit={savePeriod}>
                <SchoolField field={{ name: "name", label: "Nama gelombang", type: "text", required: true }} {...field("name")} />
                <SchoolField field={{ name: "academic_year_id", label: "Untuk tahun ajaran", type: "select", options: props.years }} {...field("academic_year_id")} />
                <SchoolField field={{ name: "opens_on", label: "Tanggal buka", type: "date", required: true }} {...field("opens_on")} />
                <SchoolField field={{ name: "closes_on", label: "Tanggal tutup", type: "date", required: true }} {...field("closes_on")} />
                <SchoolField field={{ name: "quota", label: "Kuota (kosong = tanpa batas)", type: "number" }} {...field("quota")} />
                <div className="sm:col-span-2"><SchoolField field={{ name: "description", label: "Informasi untuk pendaftar", type: "textarea" }} {...field("description")} /></div>
                <fieldset className="space-y-2 sm:col-span-2">
                    <legend className="text-sm font-medium">Berkas yang diminta</legend>
                    <p className="text-xs text-muted-foreground">Pendaftar bisa mengirimnya bersama formulir atau menyusul. Kosongkan bila berkas dibawa langsung ke sekolah.</p>
                    {props.document_types.map((item) => (
                        <label key={item.value} className="flex items-center gap-2 text-sm">
                            <Checkbox checked={period.data.documents.includes(item.value)}
                                onCheckedChange={(checked) => period.setData("documents", checked === true ? [...period.data.documents, item.value] : period.data.documents.filter((value) => value !== item.value))} />
                            {item.label}
                        </label>
                    ))}
                </fieldset>
            </FormDialog>

            <Dialog open={current !== null && !enrolling && removing === null} onOpenChange={(next: boolean) => !next && setOpenId(null)}>
                <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-xl">
                    {current && <>
                        <DialogHeader>
                            <DialogTitle>{current.name}</DialogTitle>
                            <DialogDescription>{current.registration_number} · {current.period} · {current.registered_at}</DialogDescription>
                        </DialogHeader>
                        <dl className="grid gap-3 sm:grid-cols-2">
                            {([["NISN", current.nisn], ["Jenis kelamin", current.gender_label], ["Tanggal lahir", current.birth_date], ["Asal sekolah", current.previous_school],
                                [t("Jurusan"), current.study_program], ["Wali", current.guardian_name], ["Telepon", current.phone], ["Email", current.email], ["Alamat", current.address]] as [string, string | null][])
                                .map(([label, value]) => <div key={label}><dt className="text-xs text-muted-foreground">{label}</dt><dd className="break-words">{value ?? "—"}</dd></div>)}
                        </dl>
                        {(current.documents.length > 0 || current.missing_documents.length > 0) && (
                            <section className="border-t border-border pt-4">
                                <h3 className="text-sm font-semibold">Berkas</h3>
                                <ul className="mt-2 space-y-1">
                                    {current.documents.map((item) => (
                                        <li key={item.id}><a className="inline-flex items-center gap-1.5 text-primary hover:underline" target="_blank" rel="noreferrer"
                                            href={route("school.admissions.document", { id: current.id, documentId: item.id })}><FileText className="size-4" aria-hidden="true" />{item.label} ({Math.max(1, Math.round(item.size / 1024))} KB)</a></li>
                                    ))}
                                </ul>
                                {current.missing_documents.length > 0 && <p className="mt-2 text-muted-foreground">Belum ada: {current.missing_documents.join(", ")}</p>}
                            </section>
                        )}
                        {current.status === "enrolled" ? <p className="text-muted-foreground">Pendaftar ini sudah menjadi siswa.</p> : (
                            <form className="grid gap-4 border-t border-border pt-4" onSubmit={(event) => { event.preventDefault(); decision.put(route("school.admissions.decide", current.id), { preserveScroll: true, preserveState: true }); }}>
                                <SchoolField field={{ name: "decision_status", label: "Status", type: "select", options: props.statuses.filter((item) => item.value !== "enrolled") }} value={decision.data.status} error={decision.errors.status} onChange={(value) => decision.setData("status", String(value))} />
                                <SchoolField field={{ name: "decision_note", label: current.email ? "Catatan (terlihat pendaftar dan ikut dikirim ke emailnya)" : "Catatan (terlihat oleh pendaftar)", type: "textarea" }} value={decision.data.note} error={decision.errors.note} onChange={(value) => decision.setData("note", String(value))} />
                                <div className="flex flex-wrap justify-end gap-2">
                                    <Button type="button" variant="outline" onClick={() => setRemoving({ url: route("school.admissions.destroy", current.id), title: `Hapus data ${current.name}?`, text: "Data dan berkas pendaftar dihapus permanen." })}><Trash2 aria-hidden="true" />Hapus</Button>
                                    <Button type="submit" variant={current.status === "accepted" ? "outline" : "default"} disabled={decision.processing}>Simpan status</Button>
                                    {current.status === "accepted" && <Button type="button" onClick={() => { enroll.reset(); enroll.clearErrors(); setEnrolling(true); }}><UserPlus aria-hidden="true" />{t("Jadikan siswa")}</Button>}
                                </div>
                            </form>
                        )}
                    </>}
                </DialogContent>
            </Dialog>
            <FormDialog open={enrolling && current !== null} onClose={() => setEnrolling(false)} title={`${t("Jadikan siswa")}: ${current?.name ?? ""}`} description="Data pendaftar disalin ke data siswa." submitLabel={t("Jadikan siswa")} busy={enroll.processing}
                onSubmit={() => current && enroll.post(route("school.admissions.enroll", current.id), { preserveScroll: true, onSuccess: () => { setEnrolling(false); setOpenId(null); } })}>
                <SchoolField field={{ name: "student_number", label: "NIS", type: "text", required: true }} value={enroll.data.student_number} error={enroll.errors.student_number ?? (enroll.errors as Record<string, string>).record} onChange={(value) => enroll.setData("student_number", String(value))} />
                <SchoolField field={{ name: "enroll_class", label: "Kelas", type: "select", options: props.classes, emptyLabel: "Tentukan nanti" }} value={enroll.data.school_class_id} error={enroll.errors.school_class_id} onChange={(value) => enroll.setData("school_class_id", String(value))} />
            </FormDialog>
            <ConfirmDialog open={removing !== null} onOpenChange={(next) => !next && setRemoving(null)} title={removing?.title ?? ""} description={removing?.text} busy={busy} onConfirm={remove} />
        </SchoolPage>
    );
}

import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { AlertTriangle, ArrowLeft, Download, Lock, Plus, Printer, Save, ScrollText, Trash2, Undo2 } from "lucide-react";
import { useEffect, type FormEvent } from "react";
import { Panel, SchoolField, SchoolPage, type SelectOption } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button, buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { usePermission } from "@/hooks/use-permission";
import { useSchoolTerms } from "@/lib/school-terms";
import type { ReportDocument, ReportStudent } from "@/types/school/report-card";

type Props = {
    years: SelectOption[]; semesters: SelectOption[]; attitude_options: SelectOption[]; decision_options: SelectOption[];
    selected_year: number | null; selected_semester: number; enrollment_id: number | null; generated_at: string; outdated?: boolean;
} & ({ enrolled: false; student: ReportStudent } | ({ enrolled: true } & ReportDocument));

type ReportForm = {
    semester: number; spiritual_attitude: string; social_attitude: string; homeroom_note: string;
    extracurriculars: { name: string; grade: string; note: string }[]; achievements: string[];
    subject_notes: Record<string, string>; decision: string; issued_on: string;
};

function toForm(props: Props): ReportForm {
    const record = props.enrolled ? props.record : null;
    return {
        semester: props.selected_semester,
        spiritual_attitude: record?.spiritual_attitude ?? "", social_attitude: record?.social_attitude ?? "",
        homeroom_note: record?.homeroom_note ?? "",
        extracurriculars: (record?.extracurriculars ?? []).map((row) => ({ name: row.name, grade: row.grade ?? "", note: row.note ?? "" })),
        achievements: record?.achievements ?? [],
        subject_notes: Object.fromEntries((props.enrolled ? props.subjects : []).map((row) => [String(row.subject_id), row.note ?? ""])),
        decision: record?.decision ?? "", issued_on: record?.issued_on ?? "",
    };
}

/** Cegah formula injection saat CSV dibuka di Excel/Sheets. */
const csvSafe = (value: unknown) => {
    const text = value === null || value === undefined ? "" : String(value);
    return typeof value === "string" && /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;
};

function downloadCsv(report: ReportDocument, t: (text: string) => string) {
    const rows: unknown[][] = [
        [t("Nama siswa"), report.student.name], [t("NIS"), report.student.student_number], ["Kelas", report.class_name],
        [t("Tahun ajaran"), report.year_name], ["Semester", report.semester], [],
        [t("Mata pelajaran"), "Asesmen", "Tanggal", "Nilai", "Nilai maks.", "Persentase", "Nilai akhir", report.is_college ? "Huruf" : "Predikat"],
        ...report.subjects.flatMap((subject) => subject.assessments.map((item) => [
            subject.subject, item.name, item.date, item.score, item.max_score, item.percentage,
            subject.average, report.is_college ? subject.letter : subject.predicate,
        ])),
        [], ["Hadir", "Sakit", "Izin", "Alpa"],
        [report.attendance.present, report.attendance.sick, report.attendance.excused, report.attendance.absent],
    ];
    const csv = rows.map((row) => row.map((value) => `"${csvSafe(value).replace(/"/g, '""')}"`).join(",")).join("\r\n");
    const url = URL.createObjectURL(new Blob(["\ufeff", csv], { type: "text/csv;charset=utf-8" }));
    const link = document.createElement("a");
    link.href = url;
    link.download = `${report.is_college ? "khs" : "rapor"}-${report.student.student_number}-semester-${report.semester}.csv`;
    link.click();
    URL.revokeObjectURL(url);
}

export default function SchoolReportCard(props: Props) {
    const t = useSchoolTerms();
    const { hasPermission } = usePermission();
    const form = useForm<ReportForm>(toForm(props));
    const { student } = props;
    const period = { academic_year_id: props.selected_year ?? undefined, semester: props.selected_semester };

    useEffect(() => {
        const next = toForm(props);
        form.setDefaults(next);
        form.setData(next);
        form.clearErrors();
    }, [props.enrollment_id, props.selected_semester, props.enrolled && props.record]);

    const visit = (params: Record<string, string | number | undefined>) =>
        router.get(route("school.report-card.show", { id: student.id }), params, { preserveScroll: true, replace: true });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (props.enrollment_id !== null) form.put(route("school.report-cards.update", props.enrollment_id), { preserveScroll: true });
    };
    const errors = form.errors as Record<string, string | undefined>;
    const listError = Object.entries(errors).find(([key]) => /^(extracurriculars|achievements|subject_notes)\b/.test(key))?.[1];
    const college = props.enrolled && props.is_college;
    const locked = props.enrolled && props.record.published_at !== null;
    const withdraw = () => props.enrolled && router.post(route("school.report-cards.publish"), {
        ...period, school_class_id: props.class_id, enrollment_id: props.enrollment_id, published: false,
    }, { preserveScroll: true });

    return (
        <SchoolPage
            title={`${t("Rapor")} ${student.name}`}
            description="Nilai dan kehadiran terisi otomatis. Lengkapi bagian lainnya, lalu cetak."
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" onClick={() => router.get(route("school.report-cards.index"), {
                        ...period, school_class_id: props.enrolled ? props.class_id : undefined,
                    })}>
                        <ArrowLeft aria-hidden="true" />
                        Daftar kelas
                    </Button>
                    {college && hasPermission("school.report") && (
                        <a className={buttonVariants({ variant: "outline" })} href={route("school.transcript.show", student.id)}><ScrollText aria-hidden="true" />Transkrip</a>
                    )}
                    {props.enrolled && (
                        <Button type="button" variant="outline" onClick={() => downloadCsv(props, t)}>
                            <Download aria-hidden="true" />
                            Unduh CSV
                        </Button>
                    )}
                    {props.enrolled && (
                        form.isDirty
                            ? <Button type="button" disabled title="Simpan isian sebelum mencetak"><Printer aria-hidden="true" />Cetak</Button>
                            : <a className={buttonVariants()} href={route("school.report-card.print", { id: student.id, ...period })}><Printer aria-hidden="true" />Cetak</a>
                    )}
                </div>
            }
        >
            <Panel title="Identitas">
                <div className="mb-4 grid gap-4 sm:grid-cols-2">
                    <SchoolField field={{ name: "academic_year_id", label: "Tahun ajaran", type: "select", options: props.years }}
                        value={props.selected_year} onChange={(value) => visit({ academic_year_id: String(value) || undefined })} />
                    <SchoolField field={{ name: "semester", label: "Semester", type: "select", options: props.semesters }}
                        value={props.selected_semester} onChange={(value) => visit({ academic_year_id: period.academic_year_id, semester: String(value) || undefined })} />
                </div>
                <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <Field label={t("Nama siswa")} value={student.name} />
                    <Field label={t("NIS")} value={student.student_number} />
                    {props.enrolled && <>
                        <Field label="Kelas" value={[props.class_name, props.study_program].filter(Boolean).join(" · ")} />
                        <Field label={t("Wali kelas")} value={props.homeroom_teacher} />
                        <Field label="Rata-rata nilai" value={props.summary.average === null ? null : props.summary.average.toFixed(2)} />
                        {props.grade_points ? <>
                            <Field label="IPS" value={props.grade_points.gpa?.toFixed(2)} />
                            <Field label="IPK" value={props.grade_points.cumulative_gpa?.toFixed(2)} />
                            <Field label="SKS semester / total" value={`${props.grade_points.credits} / ${props.grade_points.total_credits}`} />
                        </> : (
                            <Field label="Peringkat kelas" value={props.summary.rank ? `${props.summary.rank} dari ${props.summary.class_size}` : null} />
                        )}
                        <Field label="Sakit / izin / alpa" value={`${props.attendance.sick} / ${props.attendance.excused} / ${props.attendance.absent}`} />
                        <Field label="Status portal" value={props.record.published_at ? `Terbit ${props.record.published_at}` : "Belum terbit"} />
                    </>}
                </dl>
            </Panel>

            {!props.enrolled ? (
                <Panel title="Belum ada penempatan">
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        {t("Siswa ini belum ditempatkan pada tahun ajaran terpilih, sehingga rapor belum tersedia.")}
                    </p>
                </Panel>
            ) : (
                <form onSubmit={submit} className="space-y-4">
                    {(props.grade_points?.missing_credits ?? 0) > 0 && (
                        <Alert variant="warning">
                            <AlertTriangle />
                            <AlertDescription>
                                {props.grade_points?.missing_credits} mata kuliah belum punya SKS, jadi tidak ikut dihitung dalam IPS dan IPK. Isi SKS di menu Mata Kuliah.
                            </AlertDescription>
                        </Alert>
                    )}
                    {locked && (
                        <Alert variant={props.outdated ? "warning" : "info"}>
                            <Lock />
                            <AlertDescription className="flex flex-wrap items-center justify-between gap-3">
                                <span>{t(props.outdated
                                    ? "Nilai berubah setelah rapor ini terbit. Yang dilihat siswa masih rapor lama. Tarik lalu terbitkan lagi untuk memperbaruinya."
                                    : "Rapor ini sudah terbit, jadi isinya terkunci. Tarik dulu dari portal untuk mengubahnya.")}</span>
                                <Button type="button" variant="outline" size="sm" onClick={withdraw}><Undo2 aria-hidden="true" />Tarik rapor</Button>
                            </AlertDescription>
                        </Alert>
                    )}
                    <fieldset disabled={locked} className="min-w-0 space-y-4">
                    {listError && <Alert variant="destructive"><AlertTriangle /><AlertDescription>{listError}</AlertDescription></Alert>}

                    <Panel title="Nilai per mata pelajaran" description={college
                        ? "Nilai akhir mengikuti bobot mata kuliah, atau rata-rata semua asesmen bila bobotnya kosong."
                        : "Nilai akhir mengikuti bobot mata pelajaran, atau rata-rata semua asesmen bila bobotnya kosong. Kosongkan capaian untuk memakai kalimat otomatis."}>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t("Mata pelajaran")}</TableHead>
                                    <TableHead>Asesmen</TableHead>
                                    <TableHead className="text-right">{college ? "SKS" : "KKM"}</TableHead>
                                    <TableHead className="text-right">Nilai akhir</TableHead>
                                    <TableHead>{college ? "Huruf" : "Predikat"}</TableHead>
                                    {!college && <TableHead>Capaian kompetensi</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {props.subjects.length === 0 && (
                                    <TableRow><TableCell colSpan={6} className="py-10 text-center text-muted-foreground">Belum ada nilai pada semester ini.</TableCell></TableRow>
                                )}
                                {props.subjects.map((subject) => (
                                    <TableRow key={subject.subject_id}>
                                        <TableCell className="font-medium">{subject.subject}</TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {subject.assessments.map((item) => `${item.name}: ${item.score ?? "—"}/${item.max_score ?? "—"}`).join(", ")}
                                            {subject.missing_categories.length > 0 && <span className="block text-warning-foreground">Belum ada nilai: {subject.missing_categories.join(", ")}</span>}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{college ? subject.credits ?? "—" : subject.passing_score}</TableCell>
                                        <TableCell className={`text-right font-medium tabular-nums ${!college && !subject.passed ? "text-destructive" : ""}`}>
                                            {subject.average === null ? "—" : subject.average.toFixed(2)}
                                        </TableCell>
                                        <TableCell>{(college ? subject.letter : subject.predicate) ?? "—"}</TableCell>
                                        {!college && (
                                            <TableCell className="min-w-72">
                                                <Input value={form.data.subject_notes[subject.subject_id] ?? ""} maxLength={500}
                                                    placeholder={subject.note === null ? subject.description ?? "" : "Kalimat otomatis"}
                                                    aria-label={`Capaian kompetensi ${subject.subject}`}
                                                    onChange={(event) => form.setData("subject_notes", { ...form.data.subject_notes, [subject.subject_id]: event.target.value })} />
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Panel>

                    {!college && (
                        <Panel title="Sikap, ekstrakurikuler, dan prestasi">
                            <div className="space-y-6">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <SchoolField field={{ name: "spiritual_attitude", label: "Sikap spiritual", type: "select", options: props.attitude_options }}
                                        value={form.data.spiritual_attitude} error={errors.spiritual_attitude} onChange={(value) => form.setData("spiritual_attitude", String(value))} />
                                    <SchoolField field={{ name: "social_attitude", label: "Sikap sosial", type: "select", options: props.attitude_options }}
                                        value={form.data.social_attitude} error={errors.social_attitude} onChange={(value) => form.setData("social_attitude", String(value))} />
                                </div>

                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium">Ekstrakurikuler</legend>
                                    {form.data.extracurriculars.map((row, index) => {
                                        const patch = (change: Partial<typeof row>) => form.setData("extracurriculars",
                                            form.data.extracurriculars.map((item, i) => (i === index ? { ...item, ...change } : item)));
                                        return (
                                            <div key={index} className="grid gap-2 sm:grid-cols-[2fr_1fr_3fr_auto]">
                                                <Input required maxLength={100} placeholder="Kegiatan, mis. Pramuka" aria-label={`Kegiatan ${index + 1}`} value={row.name} onChange={(event) => patch({ name: event.target.value })} />
                                                <Input maxLength={30} placeholder="Predikat" aria-label={`Predikat kegiatan ${index + 1}`} value={row.grade} onChange={(event) => patch({ grade: event.target.value })} />
                                                <Input maxLength={255} placeholder="Keterangan" aria-label={`Keterangan kegiatan ${index + 1}`} value={row.note} onChange={(event) => patch({ note: event.target.value })} />
                                                <RemoveButton label={`Hapus kegiatan ${index + 1}`} onClick={() => form.setData("extracurriculars", form.data.extracurriculars.filter((_, i) => i !== index))} />
                                            </div>
                                        );
                                    })}
                                    <Button type="button" variant="outline" size="sm" disabled={form.data.extracurriculars.length >= 10}
                                        onClick={() => form.setData("extracurriculars", [...form.data.extracurriculars, { name: "", grade: "", note: "" }])}>
                                        <Plus aria-hidden="true" />
                                        Tambah kegiatan
                                    </Button>
                                </fieldset>

                                <fieldset className="space-y-2">
                                    <legend className="text-sm font-medium">Prestasi</legend>
                                    {form.data.achievements.map((value, index) => (
                                        <div key={index} className="flex gap-2">
                                            <Input required maxLength={255} placeholder="Mis. Juara 1 lomba sains kabupaten" aria-label={`Prestasi ${index + 1}`} value={value}
                                                onChange={(event) => form.setData("achievements", form.data.achievements.map((item, i) => (i === index ? event.target.value : item)))} />
                                            <RemoveButton label={`Hapus prestasi ${index + 1}`} onClick={() => form.setData("achievements", form.data.achievements.filter((_, i) => i !== index))} />
                                        </div>
                                    ))}
                                    <Button type="button" variant="outline" size="sm" disabled={form.data.achievements.length >= 10}
                                        onClick={() => form.setData("achievements", [...form.data.achievements, ""])}>
                                        <Plus aria-hidden="true" />
                                        Tambah prestasi
                                    </Button>
                                </fieldset>
                            </div>
                        </Panel>
                    )}

                    <Panel title="Catatan dan pengesahan">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5 sm:col-span-2">
                                <Label htmlFor="homeroom-note">{t("Catatan wali kelas")}</Label>
                                <Textarea id="homeroom-note" maxLength={1000} value={form.data.homeroom_note} aria-invalid={Boolean(errors.homeroom_note)}
                                    onChange={(event) => form.setData("homeroom_note", event.target.value)} />
                                {errors.homeroom_note && <p className="text-xs text-destructive">{errors.homeroom_note}</p>}
                            </div>
                            {!college && props.selected_semester === 2 && (
                                <SchoolField field={{ name: "decision", label: "Keputusan akhir tahun", type: "select", options: props.decision_options }}
                                    value={form.data.decision} error={errors.decision} onChange={(value) => form.setData("decision", String(value))} />
                            )}
                            <SchoolField field={{ name: "issued_on", label: "Tanggal rapor (kosong = hari ini)", type: "date" }}
                                value={form.data.issued_on} error={errors.issued_on} onChange={(value) => form.setData("issued_on", String(value))} />
                        </div>
                        <div className="mt-4 flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={form.processing || !form.isDirty}>
                                <Save aria-hidden="true" />
                                {form.processing ? "Menyimpan…" : "Simpan isian"}
                            </Button>
                            {form.isDirty && <span className="text-xs text-muted-foreground">Ada perubahan yang belum disimpan.</span>}
                        </div>
                    </Panel>
                    </fieldset>
                </form>
            )}
        </SchoolPage>
    );
}

function RemoveButton({ label, onClick }: { label: string; onClick: () => void }) {
    return <Button type="button" variant="ghost" size="icon" aria-label={label} onClick={onClick}><Trash2 aria-hidden="true" /></Button>;
}

function Field({ label, value }: { label: string; value: string | null | undefined }) {
    return (
        <div>
            <dt className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{label}</dt>
            <dd className="mt-0.5">{value || "—"}</dd>
        </div>
    );
}

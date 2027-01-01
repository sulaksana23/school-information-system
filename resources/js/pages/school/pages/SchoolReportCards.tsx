import { router } from "@inertiajs/react";
import { route } from "ziggy-js";
import { AlertTriangle, FileText, Printer, Send, Undo2 } from "lucide-react";
import { useState } from "react";
import { ConfirmDialog, Panel, SchoolField, SchoolPage, type SelectOption } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { useSchoolTerms } from "@/lib/school-terms";

type Row = {
    student_id: number; student_number: string; name: string; subjects: number; average: number | null; rank: number | null;
    has_note: boolean; enrollment_id: number; outdated: boolean; decision_label: string | null; published_at: string | null;
};
type Props = {
    years: SelectOption[]; classes: SelectOption[]; semesters: SelectOption[];
    selected_year: number | null; selected_class: number | null; selected_semester: number; students: Row[];
};

export default function SchoolReportCards(props: Props) {
    const t = useSchoolTerms();
    const [confirming, setConfirming] = useState<boolean | null>(null);
    const [target, setTarget] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const period = { academic_year_id: props.selected_year ?? undefined, semester: props.selected_semester };
    const visit = (params: Record<string, string | number | undefined>) =>
        router.get(route("school.report-cards.index"), params, { preserveScroll: true, replace: true });
    const publish = () => router.post(route("school.report-cards.publish"), {
        ...period, school_class_id: props.selected_class, published: confirming, enrollment_id: target?.enrollment_id ?? null,
    }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setConfirming(null); } });
    const ask = (next: boolean, row: Row | null = null) => { setTarget(row); setConfirming(next); };
    const outdated = props.students.filter((row) => row.outdated).length;
    const published = props.students.filter((row) => row.published_at !== null).length;
    const graded = props.students.filter((row) => row.subjects > 0).length;

    return (
        <SchoolPage title="Rapor" description="Lengkapi, terbitkan, dan cetak rapor per kelas."
            actions={props.selected_class && props.students.length > 0 && (
                <a className={buttonVariants()} href={route("school.report-cards.print-class", { classId: props.selected_class, ...period })}>
                        <Printer aria-hidden="true" />
                        Cetak satu kelas
                    </a>
            )}
        >
            <Panel title="Pilih kelas">
                <div className="grid gap-4 sm:grid-cols-3">
                    <SchoolField field={{ name: "academic_year_id", label: "Tahun ajaran", type: "select", options: props.years }}
                        value={props.selected_year} onChange={(value) => visit({ academic_year_id: String(value) || undefined })} />
                    <SchoolField field={{ name: "school_class_id", label: "Kelas", type: "select", options: props.classes }}
                        value={props.selected_class} onChange={(value) => visit({ academic_year_id: period.academic_year_id, school_class_id: String(value) || undefined })} />
                    <SchoolField field={{ name: "semester", label: "Semester", type: "select", options: props.semesters }}
                        value={props.selected_semester} onChange={(value) => visit({
                            ...period, school_class_id: props.selected_class ?? undefined, semester: String(value) || undefined,
                        })} />
                </div>
            </Panel>

            <Panel title="Daftar siswa" description={`${published} dari ${props.students.length} rapor sudah diterbitkan ke portal siswa.`}
                actions={props.students.length > 0 && <>
                    {published > 0 && (
                        <Button type="button" variant="outline" size="sm" onClick={() => ask(false)}>
                            <Undo2 aria-hidden="true" />
                            Tarik
                        </Button>
                    )}
                    <Button type="button" variant="outline" size="sm" disabled={graded === 0 || published >= graded} onClick={() => ask(true)}>
                        <Send aria-hidden="true" />
                        Terbitkan
                    </Button>
                </>}
            >
                {outdated > 0 && (
                    <Alert variant="warning" className="mb-4">
                        <AlertTriangle />
                        <AlertDescription>{t(`Nilai ${outdated} siswa berubah setelah rapornya terbit. Portal masih menampilkan rapor lama. Tarik lalu terbitkan lagi bila perubahan itu perlu masuk.`)}</AlertDescription>
                    </Alert>
                )}
                {props.classes.length === 0 ? (
                    <p className="py-10 text-center text-sm text-muted-foreground">
                        {t("Belum ada kelas yang bisa dibuka. Guru hanya dapat membuka rapor kelas yang diwalikan.")}
                    </p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t("NIS")}</TableHead>
                                <TableHead>{t("Nama siswa")}</TableHead>
                                <TableHead className="text-right">{t("Mapel dinilai")}</TableHead>
                                <TableHead className="text-right">Rata-rata</TableHead>
                                <TableHead className="text-right">Peringkat</TableHead>
                                <TableHead>{t("Catatan wali kelas")}</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">Aksi</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {props.students.length === 0 && (
                                <TableRow><TableCell colSpan={8} className="py-10 text-center text-muted-foreground">{t("Belum ada siswa pada kelas ini.")}</TableCell></TableRow>
                            )}
                            {props.students.map((row) => (
                                <TableRow key={row.student_id}>
                                    <TableCell className="tabular-nums text-muted-foreground">{row.student_number}</TableCell>
                                    <TableCell className="font-medium">{row.name}</TableCell>
                                    <TableCell className="text-right tabular-nums">{row.subjects}</TableCell>
                                    <TableCell className="text-right tabular-nums">{row.average === null ? "—" : row.average.toFixed(2)}</TableCell>
                                    <TableCell className="text-right tabular-nums">{row.rank ?? "—"}</TableCell>
                                    <TableCell>{row.has_note ? "Terisi" : "Belum diisi"}{row.decision_label ? ` · ${row.decision_label}` : ""}</TableCell>
                                    <TableCell>
                                        <Badge variant={row.published_at ? "success-outline" : "outline"}>{row.published_at ? `Terbit ${row.published_at}` : "Belum terbit"}</Badge>
                                        {row.outdated && <span className="mt-1 block text-xs text-warning-foreground">Nilai berubah</span>}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            <Button type="button" variant="ghost" size="sm"
                                                onClick={() => router.get(route("school.report-card.show", { id: row.student_id, ...period }))}>
                                                <FileText aria-hidden="true" />
                                                {row.published_at ? "Lihat" : "Isi"}
                                            </Button>
                                            {(row.published_at || row.subjects > 0) && (
                                                <Button type="button" variant="ghost" size="sm" aria-label={`${row.published_at ? "Tarik" : "Terbitkan"} rapor ${row.name}`} onClick={() => ask(!row.published_at, row)}>
                                                    {row.published_at ? <Undo2 aria-hidden="true" /> : <Send aria-hidden="true" />}
                                                    {row.published_at ? "Tarik" : "Terbitkan"}
                                                </Button>
                                            )}
                                            <a className={buttonVariants({ variant: "ghost", size: "sm" })} href={route("school.report-card.print", { id: row.student_id, ...period })}>
                                                    <Printer aria-hidden="true" />
                                                    Cetak
                                                </a>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </Panel>
            <ConfirmDialog
                open={confirming !== null}
                onOpenChange={(open) => !open && setConfirming(null)}
                title={t(`${confirming ? "Terbitkan" : "Tarik"} rapor ${target?.name ?? "kelas ini"}?`)}
                description={t(confirming
                    ? "Siswa dan wali langsung dapat melihat dan mencetaknya dari portal. Isinya terkunci sampai ditarik. Rapor tanpa nilai dilewati."
                    : "Siswa dan wali tidak dapat lagi membukanya sampai diterbitkan kembali.")}
                confirmLabel={confirming ? "Terbitkan" : "Tarik"}
                busy={busy}
                onConfirm={publish}
            />
        </SchoolPage>
    );
}

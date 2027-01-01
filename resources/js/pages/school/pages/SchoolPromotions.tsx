import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { ArrowUpRight, Info } from "lucide-react";
import { useEffect, useState } from "react";
import { ConfirmDialog, Panel, SchoolField, SchoolPage, type SelectOption } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { useSchoolTerms } from "@/lib/school-terms";

type Student = {
    enrollment_id: number; student_number: string; name: string; decision_label: string | null; already_placed: boolean;
    action: "" | "move" | "graduate"; school_class_id: number | null;
};
type Props = {
    years: SelectOption[]; target_years: SelectOption[]; classes: SelectOption[]; selected_year: number | null; selected_class: number | null;
    selected_target: number | null; next_class: number | null; is_last_grade: boolean; students: Student[];
};

const SKIP = "skip";
const GRADUATE = "graduate";

function initialChoices(students: Student[]): Record<number, string> {
    return Object.fromEntries(students.map((row) => [row.enrollment_id,
        row.already_placed ? SKIP : row.action === "graduate" ? GRADUATE : row.action === "move" && row.school_class_id ? String(row.school_class_id) : SKIP]));
}

export default function SchoolPromotions(props: Props) {
    const t = useSchoolTerms();
    const [choices, setChoices] = useState(() => initialChoices(props.students));
    const [confirming, setConfirming] = useState(false);
    const form = useForm({});
    useEffect(() => setChoices(initialChoices(props.students)), [props.students, props.selected_target]);

    const filters = { academic_year_id: props.selected_year ?? undefined, school_class_id: props.selected_class ?? undefined, target_year_id: props.selected_target ?? undefined };
    const visit = (params: Record<string, string | number | undefined>) =>
        router.get(route("school.promotions.index"), params, { preserveScroll: true, replace: true });
    const rows = props.students.filter((row) => choices[row.enrollment_id] !== SKIP);
    const graduating = rows.filter((row) => choices[row.enrollment_id] === GRADUATE).length;
    const applyToAll = (value: string) => setChoices(Object.fromEntries(props.students.map((row) => [row.enrollment_id, row.already_placed ? SKIP : value])));
    const submit = () => {
        form.transform(() => ({
            ...filters,
            students: rows.map((row) => choices[row.enrollment_id] === GRADUATE
                ? { enrollment_id: row.enrollment_id, action: "graduate" }
                : { enrollment_id: row.enrollment_id, action: "move", school_class_id: Number(choices[row.enrollment_id]) }),
        }));
        form.post(route("school.promotions.store"), { preserveScroll: true, onFinish: () => setConfirming(false) });
    };

    return (
        <SchoolPage title="Kenaikan Kelas" description="Pindahkan satu kelas sekaligus ke tahun ajaran berikutnya, atau nyatakan lulus." pageErrors={["target_year_id"]}>
            <Panel title="Pilih kelas">
                <div className="grid gap-4 sm:grid-cols-3">
                    <SchoolField field={{ name: "academic_year_id", label: "Tahun ajaran asal", type: "select", options: props.years }}
                        value={props.selected_year} onChange={(value) => visit({ academic_year_id: String(value) || undefined, school_class_id: filters.school_class_id })} />
                    <SchoolField field={{ name: "school_class_id", label: "Kelas asal", type: "select", options: props.classes }}
                        value={props.selected_class} onChange={(value) => visit({ ...filters, school_class_id: String(value) || undefined })} />
                    <SchoolField field={{ name: "target_year_id", label: "Tahun ajaran tujuan", type: "select", options: props.target_years }}
                        value={props.selected_target} onChange={(value) => visit({ ...filters, target_year_id: String(value) || undefined })} />
                </div>
            </Panel>
            {props.target_years.length === 0 && !props.is_last_grade && (
                <Alert variant="info">
                    <Info />
                    <AlertDescription>{t("Belum ada tahun ajaran setelah tahun asal. Tambahkan dulu di menu Tahun Ajaran supaya siswa bisa dipindahkan.")}</AlertDescription>
                </Alert>
            )}
            <Panel title="Daftar siswa" description="Pilihan awal mengikuti keputusan pada rapor semester 2. Periksa sebelum diproses."
                actions={props.students.length > 0 && <div className="flex flex-wrap gap-2">
                    {props.next_class && props.selected_target && <Button type="button" variant="outline" size="sm" onClick={() => applyToAll(String(props.next_class))}>Semua naik</Button>}
                    {props.is_last_grade && <Button type="button" variant="outline" size="sm" onClick={() => applyToAll(GRADUATE)}>Semua lulus</Button>}
                </div>}
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t("NIS")}</TableHead>
                            <TableHead>{t("Nama siswa")}</TableHead>
                            <TableHead>{t("Keputusan rapor")}</TableHead>
                            <TableHead>Tindakan</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {props.students.length === 0 && (
                            <TableRow><TableCell colSpan={4} className="py-10 text-center text-muted-foreground">{t("Tidak ada siswa aktif pada kelas dan tahun ajaran ini.")}</TableCell></TableRow>
                        )}
                        {props.students.map((row) => (
                            <TableRow key={row.enrollment_id}>
                                <TableCell className="tabular-nums text-muted-foreground">{row.student_number}</TableCell>
                                <TableCell className="font-medium">{row.name}</TableCell>
                                <TableCell>{row.decision_label ?? "Belum diisi"}</TableCell>
                                <TableCell className="min-w-52">
                                    {row.already_placed ? <span className="text-sm text-muted-foreground">Sudah ditempatkan pada tahun tujuan</span> : (
                                        <Select value={choices[row.enrollment_id] ?? SKIP} onValueChange={(value) => setChoices({ ...choices, [row.enrollment_id]: String(value) })}>
                                            <SelectTrigger aria-label={`Tindakan untuk ${row.name}`}><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={SKIP}>Lewati dulu</SelectItem>
                                                {props.selected_target && props.classes.map((item) => (
                                                    <SelectItem key={item.value} value={String(item.value)}>
                                                        {Number(item.value) === props.selected_class ? `Tetap di ${item.label}` : `Pindah ke ${item.label}`}
                                                    </SelectItem>
                                                ))}
                                                <SelectItem value={GRADUATE}>Lulus</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                {props.students.length > 0 && (
                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">{rows.length - graduating} pindah kelas · {graduating} lulus · {props.students.length - rows.length} dilewati</p>
                        <Button type="button" disabled={rows.length === 0 || form.processing} onClick={() => setConfirming(true)}>
                            <ArrowUpRight aria-hidden="true" />
                            Proses {rows.length} {t("siswa")}
                        </Button>
                    </div>
                )}
            </Panel>
            <ConfirmDialog open={confirming} onOpenChange={setConfirming} title={`Proses ${rows.length} ${t("siswa")}?`} confirmLabel="Proses" busy={form.processing} onConfirm={submit}
                description={t("Penempatan baru dibuat untuk tahun tujuan. Selama tahun asal masih berjalan, siswa tetap ada di absensi dan nilai kelas lamanya.")} />
        </SchoolPage>
    );
}

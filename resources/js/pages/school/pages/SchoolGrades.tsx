import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { ClipboardList, RefreshCw } from "lucide-react";
import { useEffect, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import { Panel, SchoolField, SchoolPage, SelectOption } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Lock } from "lucide-react";
import { useSchoolTerms } from "@/lib/school-terms";
type StudentRow = { enrollment_id: number; student_number: string; name: string; score: string | number | null; note: string };
type GradeForm = {
    school_class_id: string; academic_year_id: string; subject_id: string; assessment_name: string;
    assessment_date: string; max_score: string | number; semester: number; category: string; students: StudentRow[]; reason: string;
};
type Props = {
    years: SelectOption[]; classes: SelectOption[]; subjects: SelectOption[]; selected_year: number | null;
    selected_class: number | null; selected_subject: number | null; assessment_name: string;
    assessment_date: string; max_score: number; students: StudentRow[];
    semester: number; semesters: SelectOption[]; category: string; categories: SelectOption[];
    assessments: Array<{ name: string; semester: number; date: string | null; max_score: number }>;
    grade_lock?: { days: number | null; locked: boolean };
};
const EMPTY_VALUE = "__empty";
export default function SchoolGrades(props: Props) {
    const t = useSchoolTerms();
    const [filter, setFilter] = useState({
        year: String(props.selected_year ?? ""), schoolClass: String(props.selected_class ?? ""),
        subject: String(props.selected_subject ?? ""), assessment: props.assessment_name,
        semester: String(props.semester), date: props.assessment_date, maxScore: String(props.max_score),
    });
    const form = useForm<GradeForm>({
        school_class_id: String(props.selected_class ?? ""), academic_year_id: String(props.selected_year ?? ""),
        subject_id: String(props.selected_subject ?? ""), assessment_name: props.assessment_name,
        assessment_date: props.assessment_date, max_score: props.max_score, semester: props.semester, category: props.category, students: props.students, reason: "",
    });
    useEffect(() => {
        setFilter({
            year: String(props.selected_year ?? ""), schoolClass: String(props.selected_class ?? ""),
            subject: String(props.selected_subject ?? ""), assessment: props.assessment_name,
            semester: String(props.semester), date: props.assessment_date, maxScore: String(props.max_score),
        });
        form.setData({
            school_class_id: String(props.selected_class ?? ""), academic_year_id: String(props.selected_year ?? ""),
            subject_id: String(props.selected_subject ?? ""), assessment_name: props.assessment_name,
            assessment_date: props.assessment_date, max_score: props.max_score, semester: props.semester, category: props.category, students: props.students, reason: "",
        });
        form.clearErrors();
    }, [props.selected_year, props.selected_class, props.selected_subject, props.assessment_name, props.assessment_date, props.max_score, props.semester, props.category, props.students]);
    const loadRoster = () => router.get(route("school.grades.index"), {
        academic_year_id: filter.year, school_class_id: filter.schoolClass, subject_id: filter.subject,
        semester: filter.semester, assessment_name: filter.assessment, assessment_date: filter.date, max_score: filter.maxScore,
    }, { preserveScroll: true, replace: true });
    // Kelas bergantung pada tahun ajaran, dan mapel guru bergantung pada kelas.
    const reload = (params: Record<string, string>) =>
        router.get(route("school.grades.index"), params, { preserveScroll: true, replace: true });
    // Nama yang sudah ada membawa tanggal dan nilai maksimum tersimpannya.
    const pickAssessment = (name: string) => {
        const stored = props.assessments.find((item) => item.name === name && String(item.semester) === filter.semester);
        setFilter({
            ...filter, assessment: name,
            date: stored?.date ?? filter.date,
            maxScore: stored ? String(stored.max_score) : filter.maxScore,
        });
    };
    const filterChanged = filter.subject !== String(props.selected_subject ?? "") || filter.semester !== String(props.semester) || filter.assessment.trim() !== props.assessment_name;
    const locked = Boolean(props.grade_lock?.locked);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, assessment_date: filter.date, max_score: filter.maxScore }));
        form.post(route(locked ? "school.grade-corrections.store" : "school.grades.store"), { preserveScroll: true });
    };
    const setRow = (index: number, patch: Partial<StudentRow>) =>
        form.setData("students", form.data.students.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    const scored = form.data.students.filter((row) => row.score !== null && row.score !== "");
    const average = scored.length
        ? (scored.reduce((total, row) => total + Number(row.score), 0) / scored.length).toFixed(2)
        : null;
    return <SchoolPage title="Input Nilai" description="Masukkan nilai asesmen berdasarkan kelas dan mata pelajaran yang ditugaskan."
        pageErrors={["assessment_name", "assessment_date", "max_score", "semester", "subject_id", "school_class_id", "academic_year_id"]}>
        {locked && (
            <Alert variant="warning">
                <Lock />
                <AlertDescription>
                    Nilai untuk asesmen ini sudah dikunci: sekolah membatasi koreksi
                    {props.grade_lock?.days ? ` ${props.grade_lock.days} hari` : ""} setelah tanggal asesmen.
                    Ubah nilai yang salah di bawah, tulis alasannya, lalu ajukan. Nilai berubah setelah disetujui administrator sekolah.
                </AlertDescription>
            </Alert>
        )}
        <Panel title="Pilih asesmen" description="Tentukan konteks penilaian sebelum mengisi nilai siswa.">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-year">{t("Tahun ajaran")}</Label>
                    <Select value={filter.year || EMPTY_VALUE} onValueChange={(year) => reload({ academic_year_id: year })}>
                        <SelectTrigger id="grade-year" className="w-full"><SelectValue placeholder="Pilih tahun ajaran" /></SelectTrigger>
                        <SelectContent>
                            {props.years.map((item) => <SelectItem key={item.value} value={String(item.value)}>{item.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-class">Kelas</Label>
                    <Select value={filter.schoolClass || EMPTY_VALUE} onValueChange={(schoolClass) => reload({ academic_year_id: filter.year, school_class_id: schoolClass })}>
                        <SelectTrigger id="grade-class" className="w-full"><SelectValue placeholder="Pilih kelas" /></SelectTrigger>
                        <SelectContent>
                            {props.classes.map((item) => <SelectItem key={item.value} value={String(item.value)}>{item.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-subject">{t("Mata pelajaran")}</Label>
                    <Select value={filter.subject || EMPTY_VALUE} onValueChange={(value) => setFilter({ ...filter, subject: value === EMPTY_VALUE ? "" : value })}>
                        <SelectTrigger id="grade-subject" className="w-full"><SelectValue placeholder="Pilih mata pelajaran" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value={EMPTY_VALUE}>—</SelectItem>
                            {props.subjects.map((item) => <SelectItem key={item.value} value={String(item.value)}>{item.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-semester">Semester</Label>
                    <Select value={filter.semester} onValueChange={(semester) => setFilter({ ...filter, semester })}>
                        <SelectTrigger id="grade-semester" className="w-full"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {props.semesters.map((item) => <SelectItem key={item.value} value={String(item.value)}>{item.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-assessment">Nama asesmen</Label>
                    <Input id="grade-assessment" value={filter.assessment} maxLength={120}
                        list="grade-assessments" autoComplete="off"
                        onChange={(event) => pickAssessment(event.target.value)} />
                    <datalist id="grade-assessments">
                        {props.assessments.filter((item) => String(item.semester) === filter.semester).map((item) => <option key={item.name} value={item.name} />)}
                    </datalist>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-date">Tanggal asesmen</Label>
                    <Input id="grade-date" type="date" value={filter.date}
                        onChange={(event) => setFilter({ ...filter, date: event.target.value })} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="grade-max">Nilai maksimum</Label>
                    <Input id="grade-max" type="number" min="0.01" max="1000" step="0.01" value={filter.maxScore}
                        onChange={(event) => setFilter({ ...filter, maxScore: event.target.value })} />
                </div>
            </div>
            <Button type="button" variant="outline" className="mt-4" onClick={loadRoster}>
                <RefreshCw />
                Tampilkan daftar
            </Button>
        </Panel>
        <Panel title="Daftar siswa" description={`${props.students.length} siswa aktif${average ? ` · rata-rata terisi ${average}` : ""}.`}>
            {!props.selected_subject ? (
                <p className="py-10 text-center text-sm text-muted-foreground">Pilih kelas dan mata pelajaran yang sudah ditugaskan.</p>
            ) : props.students.length === 0 ? (
                <p className="py-10 text-center text-sm text-muted-foreground">Belum ada siswa aktif pada kelas dan tahun ajaran ini.</p>
            ) : (
                <form onSubmit={submit} className="space-y-4">
                    <div className={locked ? "hidden" : "max-w-xs"}>
                        <SchoolField field={{ name: "category", label: "Jenis asesmen", type: "select", options: props.categories }} value={form.data.category} error={form.errors.category}
                            onChange={(value) => value && form.setData("category", String(value))} />
                        <p className="mt-1 text-xs text-muted-foreground">{t("Dipakai bila mata pelajaran ini memiliki bobot nilai.")}</p>
                    </div>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t("NIS")}</TableHead>
                                <TableHead>{t("Nama siswa")}</TableHead>
                                <TableHead>Nilai / {filter.maxScore}</TableHead>
                                <TableHead>Catatan</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {form.data.students.map((student, index) => (
                                <TableRow key={student.enrollment_id}>
                                    <TableCell className="tabular-nums text-muted-foreground">{student.student_number}</TableCell>
                                    <TableCell className="font-medium">{student.name}</TableCell>
                                    <TableCell className="w-36">
                                        <Input type="number" min="0" max={filter.maxScore} step="0.01"
                                            value={student.score ?? ""} placeholder="Belum dinilai"
                                            aria-label={`Nilai ${student.name}`}
                                            onChange={(event) => setRow(index, { score: event.target.value })} />
                                    </TableCell>
                                    <TableCell className="min-w-56">
                                        <Input value={student.note} maxLength={500} placeholder="Opsional"
                                            aria-label={`Catatan ${student.name}`}
                                            onChange={(event) => setRow(index, { note: event.target.value })} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    {locked && (
                        <div className="max-w-xl">
                            <SchoolField field={{ name: "reason", label: "Alasan koreksi", type: "textarea", required: true }} value={form.data.reason} error={form.errors.reason}
                                onChange={(value) => form.setData("reason", String(value))} />
                        </div>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-xs text-muted-foreground">
                            {filterChanged
                                ? "Asesmen berubah. Tekan Tampilkan daftar sebelum menyimpan."
                                : `${scored.length} dari ${form.data.students.length} siswa sudah diisi nilai.`}
                        </p>
                        <Button type="submit" disabled={form.processing || filterChanged}>
                            <ClipboardList />
                            {form.processing ? "Menyimpan…" : locked ? "Ajukan koreksi" : "Simpan nilai"}
                        </Button>
                    </div>
                </form>
            )}
        </Panel>
    </SchoolPage>;
}
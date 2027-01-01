import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { ArrowLeft, Check, Info, Printer, Save, Send, Undo2 } from "lucide-react";
import { useEffect, useState } from "react";
import { Panel, SchoolField, SchoolPage } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { FormDialog } from "@/pages/school/components/FormDialog";
import { COURSE_SELECTION_BADGE, scheduleText, type CourseOffering, type CourseSelectionStatus, type CourseSelectionStudent } from "@/types/school/course-selection";

type Loaded = {
    semester: number; semester_label: string; year_name: string; student: CourseSelectionStudent; offerings: CourseOffering[]; selected: string[];
    status: CourseSelectionStatus | null; status_label: string; note: string | null; editable: boolean; credit_limit: number; previous_gpa: number | null;
};
type Props = { mode: "student"; linked: false; is_open: boolean } | ({ mode: "student"; linked: true; is_open: boolean } & Loaded) | ({ mode: "review"; is_open: true } & Loaded);

/** Formulir KRS: diisi mahasiswa dari portal, diperiksa dosen wali dari menu KRS. */
export default function SchoolCourseSelectionForm(props: Props) {
    if (props.mode === "student" && !props.linked) {
        return (
            <SchoolPage title="Kartu Rencana Studi" description="Pilih mata kuliah untuk semester ini.">
                <Alert variant="info"><Info /><AlertDescription>Akun Anda belum ditautkan ke data mahasiswa yang aktif pada tahun akademik ini. Hubungi bagian akademik.</AlertDescription></Alert>
            </SchoolPage>
        );
    }
    return <CourseForm {...props} />;
}

function CourseForm(props: Loaded & { mode: "student" | "review"; is_open: boolean }) {
    const { student } = props;
    const review = props.mode === "review";
    const form = useForm<{ courses: string[]; submit: boolean; semester: number }>({ courses: props.selected, submit: false, semester: props.semester });
    const decision = useForm<{ semester: number; status: "approved" | "returned"; note: string }>({ semester: props.semester, status: "approved", note: "" });
    const [returning, setReturning] = useState(false);
    const selectedKey = props.selected.join(",");
    useEffect(() => {
        form.setDefaults({ courses: props.selected, submit: false, semester: props.semester });
        form.setData({ courses: props.selected, submit: false, semester: props.semester });
    }, [selectedKey, props.semester, props.status]);

    const canEdit = review ? props.editable || props.status === "submitted" : props.editable && props.is_open;
    const chosen = props.offerings.filter((course) => form.data.courses.includes(course.key));
    const credits = chosen.reduce((total, course) => total + (course.credits ?? 0), 0);
    const courseError = Object.entries(form.errors).find(([key]) => key.startsWith("courses"))?.[1];
    const toggle = (key: string, checked: boolean) =>
        form.setData("courses", checked ? [...form.data.courses, key] : form.data.courses.filter((item) => item !== key));
    const save = (submit: boolean) => {
        form.transform((data) => ({ ...data, submit }));
        if (review) form.put(route("school.course-selections.update", student.enrollment_id), { preserveScroll: true });
        else form.post(route("portal.course-selection.store"), { preserveScroll: true });
    };
    const decide = (status: "approved" | "returned") => {
        decision.transform((data) => ({ ...data, semester: props.semester, status }));
        decision.put(route("school.course-selections.review", student.enrollment_id), { preserveScroll: true, onSuccess: () => { setReturning(false); decision.reset("note"); } });
    };
    const printUrl = review
        ? route("school.course-selections.print", { enrollmentId: student.enrollment_id, semester: props.semester })
        : route("portal.course-selection.print", { semester: props.semester });

    return (
        <SchoolPage title={review ? `KRS ${student.name}` : "Kartu Rencana Studi"} description={`${props.year_name} · Semester ${props.semester_label}`}
            actions={<>
                <Button type="button" variant="outline" onClick={() => router.get(review ? route("school.course-selections.index", { semester: props.semester }) : route("portal.index"))}>
                    <ArrowLeft aria-hidden="true" />Kembali
                </Button>
                {props.status && <a className={buttonVariants({ variant: "outline" })} href={printUrl}><Printer aria-hidden="true" />Cetak</a>}
            </>}
        >
            <Panel>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <h2 className="text-lg font-semibold text-secondary-foreground">{student.name}</h2>
                        <p className="text-sm text-muted-foreground">NIM {student.student_number} · {[student.class_name, student.study_program].filter(Boolean).join(" · ")}</p>
                        <p className="text-sm text-muted-foreground">Dosen wali: {student.advisor ?? "belum ditentukan"}</p>
                    </div>
                    <Badge variant={props.status ? COURSE_SELECTION_BADGE[props.status] : "outline"}>{props.status_label}</Badge>
                </div>
            </Panel>
            {props.status === "returned" && props.note && <Alert variant="warning"><Undo2 /><AlertDescription>Catatan dosen wali: {props.note}</AlertDescription></Alert>}
            {!review && !props.is_open && <Alert variant="info"><Info /><AlertDescription>Masa pengisian KRS sedang ditutup.</AlertDescription></Alert>}
            {courseError && <Alert variant="destructive"><Info /><AlertDescription>{courseError}</AlertDescription></Alert>}

            <Panel title="Mata kuliah yang dibuka" description={`Batas ${props.credit_limit} SKS${props.previous_gpa === null ? "" : ` berdasarkan IP semester sebelumnya ${props.previous_gpa.toFixed(2)}`}.`}>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-10"><span className="sr-only">Pilih</span></TableHead>
                            <TableHead>Mata kuliah</TableHead>
                            <TableHead>Kelas</TableHead>
                            <TableHead className="text-right">SKS</TableHead>
                            <TableHead>Dosen</TableHead>
                            <TableHead>Jadwal</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {props.offerings.length === 0 && (
                            <TableRow><TableCell colSpan={6} className="py-10 text-center text-muted-foreground">Belum ada mata kuliah yang dibuka. Atur lewat menu Penugasan Dosen.</TableCell></TableRow>
                        )}
                        {props.offerings.map((course) => {
                            const checked = form.data.courses.includes(course.key);
                            const takenElsewhere = !checked && chosen.some((item) => item.subject_id === course.subject_id);
                            return (
                                <TableRow key={course.key} data-state={checked ? "selected" : undefined}>
                                    <TableCell>
                                        <Checkbox checked={checked} disabled={!canEdit || takenElsewhere} aria-label={`Pilih ${course.subject} kelas ${course.class_name}`}
                                            onCheckedChange={(value) => toggle(course.key, value === true)} />
                                    </TableCell>
                                    <TableCell><span className="font-medium">{course.subject}</span><span className="block text-xs text-muted-foreground">{course.code}</span></TableCell>
                                    <TableCell>{course.class_name}</TableCell>
                                    <TableCell className="text-right tabular-nums">{course.credits ?? "—"}</TableCell>
                                    <TableCell>{course.teachers || "—"}</TableCell>
                                    <TableCell className="text-sm text-muted-foreground">{scheduleText(course)}</TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p className={`text-sm font-medium tabular-nums ${credits > props.credit_limit ? "text-destructive" : ""}`}>{chosen.length} mata kuliah · {credits} dari {props.credit_limit} SKS</p>
                    <div className="flex flex-wrap gap-2">
                        {canEdit && !review && <>
                            <Button type="button" variant="outline" disabled={form.processing || chosen.length === 0} onClick={() => save(false)}><Save aria-hidden="true" />Simpan draf</Button>
                            <Button type="button" disabled={form.processing || chosen.length === 0 || credits > props.credit_limit} onClick={() => save(true)}><Send aria-hidden="true" />Ajukan ke dosen wali</Button>
                        </>}
                        {review && (props.status === "submitted" || props.status === "approved") && (
                            <Button type="button" variant="outline" disabled={decision.processing} onClick={() => setReturning(true)}><Undo2 aria-hidden="true" />Kembalikan</Button>
                        )}
                        {canEdit && review && (form.isDirty || props.status !== "submitted") && (
                            <Button type="button" disabled={form.processing || chosen.length === 0} onClick={() => save(true)}><Save aria-hidden="true" />Simpan pilihan</Button>
                        )}
                        {review && props.status === "submitted" && !form.isDirty && (
                            <Button type="button" disabled={decision.processing} onClick={() => decide("approved")}><Check aria-hidden="true" />Setujui</Button>
                        )}
                    </div>
                </div>
            </Panel>
            <FormDialog open={returning} onClose={() => setReturning(false)} title="Kembalikan KRS" description="Mahasiswa dapat mengubah lalu mengajukan lagi."
                submitLabel="Kembalikan" busy={decision.processing} onSubmit={() => decide("returned")}>
                <div className="sm:col-span-2">
                    <SchoolField field={{ name: "note", label: "Yang perlu diperbaiki", type: "textarea", required: true }} value={decision.data.note}
                        error={decision.errors.note} onChange={(value) => decision.setData("note", String(value))} />
                </div>
            </FormDialog>
        </SchoolPage>
    );
}

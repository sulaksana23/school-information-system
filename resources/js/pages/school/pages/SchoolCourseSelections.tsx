import { router } from "@inertiajs/react";
import { route } from "ziggy-js";
import { Eye, Lock, LockOpen, Printer } from "lucide-react";
import { Panel, SchoolField, SchoolPage, type SelectOption } from "@/components/common/SchoolShared";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { usePermission } from "@/hooks/use-permission";
import { COURSE_SELECTION_BADGE, type CourseSelectionStatus } from "@/types/school/course-selection";

type Row = {
    enrollment_id: number; student_number: string; name: string; class_name: string;
    status: CourseSelectionStatus | null; status_label: string; courses: number; credits: number;
};
type Props = {
    year_name: string | null; classes: SelectOption[]; semesters: SelectOption[]; selected_class: number | null;
    selected_semester: number; open_semester: number | null; students: Row[];
};

export default function SchoolCourseSelections(props: Props) {
    const { hasPermission } = usePermission();
    const visit = (params: Record<string, string | number | undefined>) =>
        router.get(route("school.course-selections.index"), params, { preserveScroll: true, replace: true });
    const setPeriod = (semester: number | null) => router.put(route("school.course-selections.period"), { semester }, { preserveScroll: true });
    const rows = [...props.students].sort((a, b) => Number(b.status === "submitted") - Number(a.status === "submitted"));
    const waiting = props.students.filter((row) => row.status === "submitted").length;
    const isOpen = props.open_semester === props.selected_semester;

    return (
        <SchoolPage title="KRS Mahasiswa" description="Periksa dan setujui rencana studi yang diajukan mahasiswa."
            actions={hasPermission("school.manage") && (
                <Button type="button" variant={isOpen ? "outline" : "default"} onClick={() => setPeriod(isOpen ? null : props.selected_semester)}>
                    {isOpen ? <Lock aria-hidden="true" /> : <LockOpen aria-hidden="true" />}
                    {isOpen ? "Tutup pengisian" : `Buka pengisian semester ${props.selected_semester}`}
                </Button>
            )}
        >
            <Panel title="Pilih kelas" description={props.open_semester ? `Pengisian KRS semester ${props.open_semester} sedang dibuka untuk mahasiswa.` : "Pengisian KRS sedang ditutup."}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <SchoolField field={{ name: "school_class_id", label: "Kelas", type: "select", options: props.classes, emptyLabel: "Semua kelas" }}
                        value={props.selected_class} onChange={(value) => visit({ school_class_id: String(value) || undefined, semester: props.selected_semester })} />
                    <SchoolField field={{ name: "semester", label: "Semester", type: "select", options: props.semesters }}
                        value={props.selected_semester} onChange={(value) => visit({ school_class_id: props.selected_class ?? undefined, semester: String(value) || undefined })} />
                </div>
            </Panel>
            <Panel title="Daftar KRS" description={`${props.year_name ?? "Belum ada tahun akademik aktif"} · ${waiting} menunggu persetujuan.`}>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>NIM</TableHead>
                            <TableHead>Nama mahasiswa</TableHead>
                            <TableHead>Kelas</TableHead>
                            <TableHead className="text-right">Mata kuliah</TableHead>
                            <TableHead className="text-right">SKS</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {props.students.length === 0 && (
                            <TableRow><TableCell colSpan={7} className="py-10 text-center text-muted-foreground">Belum ada mahasiswa aktif.</TableCell></TableRow>
                        )}
                        {rows.map((row) => {
                            const params = { enrollmentId: row.enrollment_id, semester: props.selected_semester };
                            return (
                                <TableRow key={row.enrollment_id}>
                                    <TableCell className="tabular-nums text-muted-foreground">{row.student_number}</TableCell>
                                    <TableCell className="font-medium">{row.name}</TableCell>
                                    <TableCell>{row.class_name}</TableCell>
                                    <TableCell className="text-right tabular-nums">{row.courses}</TableCell>
                                    <TableCell className="text-right tabular-nums">{row.credits}</TableCell>
                                    <TableCell><Badge variant={row.status ? COURSE_SELECTION_BADGE[row.status] : "outline"}>{row.status_label}</Badge></TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            <Button type="button" variant="ghost" size="sm" onClick={() => router.get(route("school.course-selections.show", params))}><Eye aria-hidden="true" />Buka</Button>
                                            {row.status && <a className={buttonVariants({ variant: "ghost", size: "sm" })} href={route("school.course-selections.print", params)}><Printer aria-hidden="true" />Cetak</a>}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
                <p className="mt-3 text-xs text-muted-foreground">Mahasiswa tanpa KRS yang disetujui tetap masuk daftar nilai paket mata kuliah kelasnya.</p>
            </Panel>
        </SchoolPage>
    );
}

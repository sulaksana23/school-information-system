import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { Plus, Trash2 } from "lucide-react";
import { useMemo, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
    ConfirmDialog,
    FieldSpec,
    Panel,
    SchoolField,
    SchoolPage,
    TableColumn,
} from "@/components/common/SchoolShared";
import { useSchoolTerms } from "@/lib/school-terms";
type FormValue = string | number | boolean | null;
type Props = {
    type: "enrollments" | "teacher-assignments"; title: string; description: string;
    fields: FieldSpec[]; columns: TableColumn[]; records: Array<Record<string, unknown> & { id: number }>;
    status_options?: Array<{ value: string; label: string }>;
    year_options: Array<{ value: number; label: string }>; selected_year: number | null;
};
function blank(fields: FieldSpec[]) { return Object.fromEntries(fields.map((field) => [field.name, ""])) as Record<string, FormValue>; }
export default function SchoolRelation(props: Props) {
    const t = useSchoolTerms();
    const form = useForm<Record<string, FormValue>>(useMemo(() => blank(props.fields), [props.fields]));
    const [deleting, setDeleting] = useState<number | null>(null);
    const storeRoute = props.type === "enrollments" ? "school.enrollments.store" : "school.teacher-assignments.store";
    const deleteRoute = props.type === "enrollments" ? "school.enrollments.destroy" : "school.teacher-assignments.destroy";
    const indexRoute = props.type === "enrollments" ? "school.enrollments.index" : "school.teacher-assignments.index";
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route(storeRoute), { preserveScroll: true, onSuccess: () => form.setData(blank(props.fields)) });
    };
    const confirmDelete = () => {
        if (deleting === null) return;
        router.delete(route(deleteRoute, { id: deleting }), {
            preserveScroll: true,
            onFinish: () => setDeleting(null),
        });
    };
    return <SchoolPage title={props.title} description={props.description}>
        <Panel title={`Tambah ${props.title.toLowerCase()}`} description="Pilih data yang sudah tersedia, lalu simpan.">
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {props.fields.map((field) => <SchoolField key={field.name} field={field} value={form.data[field.name]}
                        onChange={(value) => form.setData(field.name, value)} error={form.errors[field.name]} />)}
                </div>
                <Button type="submit" disabled={form.processing}>
                    <Plus />
                    {form.processing ? "Menyimpan…" : "Simpan"}
                </Button>
            </form>
        </Panel>
        <Panel
            title={`Daftar ${props.title.toLowerCase()}`}
            description={`${props.records.length} baris tersimpan.`}
            actions={props.year_options.length > 0 && (
                <div className="flex items-center gap-2">
                    <span className="text-sm text-muted-foreground">Tahun ajaran</span>
                    <select
                        aria-label="Filter tahun ajaran"
                        className="h-9 rounded-sm border border-input bg-background px-3 text-sm"
                        value={props.selected_year ?? ""}
                        onChange={(event) => router.get(route(indexRoute), { academic_year_id: event.target.value }, { preserveScroll: true })}
                    >
                        <option value="">Semua tahun</option>
                        {props.year_options.map((year) => <option key={year.value} value={year.value}>{year.label}</option>)}
                    </select>
                </div>
            )}
        >
            <Table>
                <TableHeader>
                    <TableRow>
                        {props.columns.map((column) => <TableHead key={column.key}>{t(column.label)}</TableHead>)}
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {props.records.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={props.columns.length + 1} className="py-10 text-center text-muted-foreground">
                                Belum ada data.
                            </TableCell>
                        </TableRow>
                    ) : props.records.map((row) => (
                        <TableRow key={row.id}>
                            {props.columns.map((column) => <TableCell key={column.key}>
                                {column.key === "status" && props.status_options ? (
                                    <select
                                        aria-label={`Status ${String(row.student)}`}
                                        className="h-8 rounded-sm border border-input bg-background px-2 text-sm"
                                        value={String(row.status_value)}
                                        onChange={(event) => router.put(route("school.enrollments.update", { id: row.id }), { status: event.target.value }, { preserveScroll: true })}
                                    >
                                        {props.status_options.map((item) => <option key={item.value} value={item.value}>{item.label}</option>)}
                                    </select>
                                ) : String(row[column.key] ?? "—")}
                            </TableCell>)}
                            <TableCell className="text-right">
                                <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={() => setDeleting(row.id)}>
                                    <Trash2 />
                                    Hapus
                                </Button>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </Panel>
        <ConfirmDialog
            open={deleting !== null}
            onOpenChange={(open) => !open && setDeleting(null)}
            title="Hapus data ini?"
            description="Data yang sudah dipakai absensi atau nilai tidak dapat dihapus."
            onConfirm={confirmDelete}
        />
    </SchoolPage>;
}
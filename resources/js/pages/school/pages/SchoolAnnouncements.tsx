import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { Pencil, Pin, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { ConfirmDialog, type PaginationMeta, Panel, SchoolField, SchoolPage, type SelectOption, ServerPagination } from "@/components/common/SchoolShared";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { FormDialog } from "@/pages/school/components/FormDialog";

type State = "scheduled" | "active" | "ended";
type Row = {
    id: number; title: string; body: string; audience: string; audience_label: string; starts_on: string; ends_on: string | null;
    is_pinned: boolean; author: string | null; state: State;
};
type Props = { announcements: Row[]; pagination: PaginationMeta; audiences: SelectOption[]; today: string };

const STATE: Record<State, { label: string; variant: "info-outline" | "success-outline" | "outline" }> = {
    scheduled: { label: "Terjadwal", variant: "info-outline" }, active: { label: "Tayang", variant: "success-outline" }, ended: { label: "Berakhir", variant: "outline" },
};

/** Pengumuman sekolah; yang sedang tayang muncul di dasbor dan portal. */
export default function SchoolAnnouncements({ announcements, pagination, audiences, today }: Props) {
    const [editing, setEditing] = useState<number | "new" | null>(null);
    const [removing, setRemoving] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const form = useForm({ title: "", body: "", audience: "all", starts_on: today, ends_on: "", is_pinned: false });

    const edit = (row: Row | null) => {
        form.clearErrors();
        form.setData(row === null ? { title: "", body: "", audience: "all", starts_on: today, ends_on: "", is_pinned: false }
            : { title: row.title, body: row.body, audience: row.audience, starts_on: row.starts_on, ends_on: row.ends_on ?? "", is_pinned: row.is_pinned });
        setEditing(row?.id ?? "new");
    };
    const save = () => {
        const options = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === "new") form.post(route("school.announcements.store"), options);
        else if (editing !== null) form.put(route("school.announcements.update", editing), options);
    };
    const remove = () => removing && router.delete(route("school.announcements.destroy", removing.id), {
        preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRemoving(null); },
    });
    const field = (name: "title" | "body" | "audience" | "starts_on" | "ends_on") => ({
        value: form.data[name], error: form.errors[name], onChange: (value: string | number | boolean) => form.setData(name, String(value)),
    });

    return (
        <SchoolPage title="Pengumuman" description="Tampil di dasbor guru dan staf, serta di portal siswa dan wali."
            actions={<Button type="button" onClick={() => edit(null)}><Plus aria-hidden="true" />Pengumuman baru</Button>}>
            <Panel title="Daftar pengumuman" description={`${pagination.total} pengumuman.`}>
                {announcements.length === 0 ? <p className="py-8 text-center text-sm text-muted-foreground">Belum ada pengumuman.</p> : (
                    <ul className="space-y-3">
                        {announcements.map((row) => (
                            <li key={row.id} className="flex items-start justify-between gap-3 rounded-lg border border-border p-3 text-sm">
                                <div className="min-w-0">
                                    <p className="flex flex-wrap items-center gap-2 font-medium">
                                        {row.is_pinned && <Pin className="size-4 text-primary" aria-label="Disematkan" />}{row.title}
                                        <Badge variant={STATE[row.state].variant}>{STATE[row.state].label}</Badge>
                                    </p>
                                    <p className="mt-1 text-muted-foreground">{row.audience_label} · {row.starts_on}{row.ends_on ? ` s.d. ${row.ends_on}` : ""}{row.author ? ` · ${row.author}` : ""}</p>
                                    <p className="mt-2 max-w-prose whitespace-pre-line break-words">{row.body}</p>
                                </div>
                                <div className="flex shrink-0 gap-1">
                                    <Button type="button" variant="ghost" size="icon" aria-label={`Ubah ${row.title}`} onClick={() => edit(row)}><Pencil aria-hidden="true" /></Button>
                                    <Button type="button" variant="ghost" size="icon" aria-label={`Hapus ${row.title}`} onClick={() => setRemoving(row)}><Trash2 aria-hidden="true" /></Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <ServerPagination meta={pagination} onPageChange={(page) => router.get(route("school.announcements.index"), { page }, { preserveScroll: true })} />
            </Panel>
            <FormDialog open={editing !== null} onClose={() => setEditing(null)} title={editing === "new" ? "Pengumuman baru" : "Ubah pengumuman"} submitLabel="Simpan" busy={form.processing} onSubmit={save}>
                <div className="sm:col-span-2"><SchoolField field={{ name: "title", label: "Judul", type: "text", required: true }} {...field("title")} /></div>
                <div className="sm:col-span-2"><SchoolField field={{ name: "body", label: "Isi", type: "textarea", required: true }} {...field("body")} /></div>
                <div className="sm:col-span-2"><SchoolField field={{ name: "audience", label: "Penerima", type: "select", required: true, options: audiences }} {...field("audience")} /></div>
                <SchoolField field={{ name: "starts_on", label: "Tayang mulai", type: "date", required: true }} {...field("starts_on")} />
                <SchoolField field={{ name: "ends_on", label: "Sampai (kosong = tanpa batas)", type: "date" }} {...field("ends_on")} />
                <div className="sm:col-span-2"><SchoolField field={{ name: "is_pinned", label: "Sematkan di urutan teratas", type: "checkbox" }} value={form.data.is_pinned} error={form.errors.is_pinned} onChange={(value) => form.setData("is_pinned", value === true)} /></div>
            </FormDialog>
            <ConfirmDialog open={removing !== null} onOpenChange={(next) => !next && setRemoving(null)} title={`Hapus ${removing?.title ?? ""}?`} description="Pengumuman langsung hilang dari dasbor dan portal." busy={busy} onConfirm={remove} />
        </SchoolPage>
    );
}

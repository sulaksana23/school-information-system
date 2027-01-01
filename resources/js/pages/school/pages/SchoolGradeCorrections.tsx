import { router, useForm } from "@inertiajs/react";
import { route } from "ziggy-js";
import { Check, X } from "lucide-react";
import { useState } from "react";
import { type PaginationMeta, Panel, SchoolField, SchoolPage, type SelectOption, ServerPagination } from "@/components/common/SchoolShared";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { useSchoolTerms } from "@/lib/school-terms";
import { FormDialog } from "@/pages/school/components/FormDialog";

type Status = "pending" | "approved" | "rejected";
type Change = { enrollment_id: number; name: string; old_score: number | null; score: number; old_note: string; note: string };
type Correction = {
    id: number; class_name: string | null; subject: string | null; semester: number; assessment_name: string; assessment_date: string; max_score: number;
    reason: string; status: Status; status_label: string; review_note: string | null; requested_by: string | null; requested_at: string | null;
    reviewed_by: string | null; reviewed_at: string | null; changes: Change[];
};
type Props = { corrections: Correction[]; pagination: PaginationMeta; selected_status: Status | null; statuses: SelectOption[]; can_review: boolean };

const BADGE: Record<Status, "warning-outline" | "success-outline" | "destructive-outline"> = { pending: "warning-outline", approved: "success-outline", rejected: "destructive-outline" };

/** Permintaan koreksi nilai terkunci dan keputusannya. */
export default function SchoolGradeCorrections({ corrections, pagination, selected_status, statuses, can_review }: Props) {
    const t = useSchoolTerms();
    const [deciding, setDeciding] = useState<{ row: Correction; status: "approved" | "rejected" } | null>(null);
    const form = useForm({ status: "", note: "" });
    const visit = (params: Record<string, string | number>) => router.get(route("school.grade-corrections.index"), params, { preserveScroll: true });
    const decide = (row: Correction, status: "approved" | "rejected") => {
        form.clearErrors();
        form.setData({ status, note: "" });
        setDeciding({ row, status });
    };
    const submit = () => deciding && form.put(route("school.grade-corrections.review", deciding.row.id), { preserveScroll: true, onSuccess: () => setDeciding(null), onError: (errors) => { if (!errors.note) setDeciding(null); } });

    return (
        <SchoolPage title="Koreksi Nilai" description={can_review ? "Periksa perubahan nilai terkunci yang diajukan guru." : "Perubahan nilai terkunci yang Anda ajukan. Ajukan dari halaman Input Nilai."}>
            <Panel title="Permintaan koreksi" description={`${pagination.total} permintaan.`}>
                <div className="mb-4 max-w-xs">
                    <SchoolField field={{ name: "filter_status", label: "Status", type: "select", options: statuses, emptyLabel: "Semua status" }} value={selected_status} onChange={(value) => visit(value ? { status: String(value) } : {})} />
                </div>
                {corrections.length === 0 ? <p className="py-8 text-center text-sm text-muted-foreground">Belum ada permintaan koreksi.</p> : (
                    <ul className="space-y-4">
                        {corrections.map((row) => (
                            <li key={row.id} className="rounded-lg border border-border p-4 text-sm">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="font-semibold text-secondary-foreground">{row.subject} · {row.class_name}</p>
                                        <p className="text-muted-foreground">{row.assessment_name} · {row.assessment_date} · Semester {row.semester}</p>
                                        <p className="text-muted-foreground">Diajukan {row.requested_by ?? "akun yang sudah dihapus"}, {row.requested_at}</p>
                                    </div>
                                    <Badge variant={BADGE[row.status]}>{row.status_label}</Badge>
                                </div>
                                <p className="mt-3 max-w-prose whitespace-pre-line break-words"><span className="font-medium">Alasan:</span> {row.reason}</p>
                                <Table className="mt-3">
                                    <TableHeader><TableRow>
                                        <TableHead>{t("Nama siswa")}</TableHead><TableHead>Nilai lama / {row.max_score}</TableHead><TableHead>Nilai baru</TableHead><TableHead>Catatan</TableHead>
                                    </TableRow></TableHeader>
                                    <TableBody>
                                        {row.changes.map((item) => (
                                            <TableRow key={item.enrollment_id}>
                                                <TableCell className="font-medium">{item.name}</TableCell>
                                                <TableCell className="tabular-nums text-muted-foreground">{item.old_score ?? "Belum dinilai"}</TableCell>
                                                <TableCell className="font-semibold tabular-nums">{item.score}</TableCell>
                                                <TableCell>{item.note || "—"}{item.note !== item.old_note && item.old_note ? <span className="block text-xs text-muted-foreground">Sebelumnya: {item.old_note}</span> : null}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                                {row.status !== "pending" && <p className="mt-3 text-muted-foreground">{row.status_label} oleh {row.reviewed_by ?? "akun yang sudah dihapus"}, {row.reviewed_at}{row.review_note ? `: ${row.review_note}` : ""}</p>}
                                {can_review && row.status === "pending" && (
                                    <div className="mt-4 flex flex-wrap justify-end gap-2">
                                        <Button type="button" variant="outline" onClick={() => decide(row, "rejected")}><X aria-hidden="true" />Tolak</Button>
                                        <Button type="button" onClick={() => decide(row, "approved")}><Check aria-hidden="true" />Setujui</Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <ServerPagination meta={pagination} onPageChange={(page) => visit({ ...(selected_status ? { status: selected_status } : {}), page })} />
            </Panel>
            <FormDialog open={deciding !== null} onClose={() => setDeciding(null)} title={deciding?.status === "approved" ? "Setujui koreksi?" : "Tolak koreksi?"}
                description={deciding?.status === "approved" ? `${deciding.row.changes.length} nilai langsung diperbarui. Rapor yang sudah terbit ditandai perlu diterbitkan ulang.` : "Nilai tidak berubah. Guru bisa mengajukan lagi."}
                submitLabel={deciding?.status === "approved" ? "Setujui" : "Tolak"} busy={form.processing} onSubmit={submit}>
                <div className="sm:col-span-2"><SchoolField field={{ name: "note", label: deciding?.status === "approved" ? "Catatan (opsional)" : "Alasan penolakan", type: "textarea", required: deciding?.status === "rejected" }} value={form.data.note} error={form.errors.note} onChange={(value) => form.setData("note", String(value))} /></div>
            </FormDialog>
        </SchoolPage>
    );
}

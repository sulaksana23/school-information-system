import { CalendarCheck2, CalendarX2, ClipboardList, GraduationCap, ListChecks, Printer, UserRound } from "lucide-react";
import { route } from "ziggy-js";
import { AnnouncementList, type AnnouncementItem } from "@/components/common/AnnouncementList";
import { StatCard } from "@/components/common/stat-card";
import { Panel, SchoolPage } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { buttonVariants } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { monthLabel, rupiah } from "@/lib/money";
import { useSchoolTerms } from "@/lib/school-terms";
import { INVOICE_BADGE, type PortalInvoice } from "@/types/school/finance";

type Props = {
    linked: boolean;
    today: string;
    announcements: AnnouncementItem[];
    student?: {
        name: string; student_number: string; nisn: string | null;
        status_label: string; class_name: string | null; year_name: string | null;
    };
    attendance?: { total: number; present: number; sick: number; excused: number; absent: number };
    grades?: { subject: string | null; semester: number; assessments: number; average: number | null; latest: string | null }[];
    report_cards?: { academic_year_id: number; semester: number; year_name: string | null; published_at: string | null }[];
    invoices?: PortalInvoice[];
    is_college?: boolean;
    schedule?: { id: number; day_label: string; starts_at: string; ends_at: string; subject: string | null; teacher: string | null; room: string | null }[];
};

/** Portal baca-saja untuk siswa/wali yang akunnya ditautkan ke data siswa. */
export default function PortalIndex({ linked, today, announcements, student, attendance, grades = [], report_cards = [], invoices = [], is_college, schedule = [] }: Props) {
    const t = useSchoolTerms();
    if (!linked || !student || !attendance) {
        return (
            <SchoolPage title="Portal Siswa" description="Ringkasan kehadiran, nilai, dan jadwal siswa.">
                <Alert variant="info">
                    <UserRound />
                    <AlertDescription>
                        Akun Anda belum ditautkan ke data siswa. Minta administrator sekolah menautkan akun Anda pada
                        halaman Data Siswa (kolom “Akun portal”) untuk melihat kehadiran, nilai, dan jadwal.
                    </AlertDescription>
                </Alert>
                <AnnouncementList items={announcements} />
            </SchoolPage>
        );
    }

    const grouped = new Map<string, NonNullable<Props["schedule"]>>();
    for (const row of schedule) {
        const list = grouped.get(row.day_label) ?? [];
        list.push(row);
        grouped.set(row.day_label, list);
    }

    return (
        <SchoolPage
            title="Portal Siswa"
            actions={is_college && <a className={buttonVariants()} href={route("portal.course-selection")}><ListChecks aria-hidden="true" />Isi KRS</a>}
            description={`Ringkasan ${student.name}${student.class_name ? ` · ${student.class_name}` : ""}${student.year_name ? ` · ${student.year_name}` : ""}.`}
        >
                <AnnouncementList items={announcements} />

                <Panel>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="space-y-1">
                            <h2 className="text-lg font-semibold text-secondary-foreground">{student.name}</h2>
                            <p className="text-sm text-muted-foreground">
                                {t("NIS")} {student.student_number}
                                {student.nisn ? ` · NISN ${student.nisn}` : ""}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="success-outline">{student.status_label}</Badge>
                            {student.class_name && <Badge variant="outline">{student.class_name}</Badge>}
                            <span className="text-xs text-muted-foreground">Per {today}</span>
                        </div>
                    </div>
                </Panel>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard title="Catatan absensi" value={attendance.total} icon={CalendarCheck2} tone="neutral" subtitle="Tahun ajaran ini" />
                    <StatCard title="Hadir" value={attendance.present} icon={GraduationCap} tone="success" subtitle="Status hadir" />
                    <StatCard title="Sakit / izin" value={attendance.sick + attendance.excused} icon={CalendarX2} tone="warning" subtitle="Sakit dan izin" />
                    <StatCard title="Alpa" value={attendance.absent} icon={CalendarX2} tone="destructive" subtitle="Tanpa keterangan" />
                </div>

                <Panel title="Nilai per mata pelajaran" description={`${grades.length} mata pelajaran memiliki nilai.`}>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{t("Mata pelajaran")}</TableHead>
                                <TableHead>Semester</TableHead>
                                <TableHead>Jumlah asesmen</TableHead>
                                <TableHead>Nilai akhir</TableHead>
                                <TableHead>Asesmen terakhir</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {grades.length === 0 ? (
                                <TableRow>
                                    <TableCell colSpan={5} className="py-10 text-center text-muted-foreground">
                                        Belum ada nilai yang dipublikasikan.
                                    </TableCell>
                                </TableRow>
                            ) : grades.map((row) => (
                                <TableRow key={`${row.semester}-${row.subject}`}>
                                    <TableCell className="font-medium">{row.subject ?? "—"}</TableCell>
                                    <TableCell className="tabular-nums">{row.semester}</TableCell>
                                    <TableCell className="tabular-nums">{row.assessments}</TableCell>
                                    <TableCell className="tabular-nums">
                                        {row.average === null ? "—" : `${Number(row.average).toFixed(2)}%`}
                                    </TableCell>
                                    <TableCell>{row.latest ?? "—"}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Nilai akhir mengikuti bobot tiap jenis asesmen bila sekolah mengaturnya.
                    </p>
                </Panel>

                <Panel title="Rapor" description="Rapor yang sudah diterbitkan sekolah.">
                    {report_cards.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">{t("Belum ada rapor yang diterbitkan.")}</p>
                    ) : (
                        <ul className="space-y-2">
                            {report_cards.map((row) => (
                                <li key={`${row.academic_year_id}-${row.semester}`} className="flex flex-wrap items-center justify-between gap-3 rounded-sm border border-border px-3 py-2 text-sm">
                                    <span className="font-medium">{row.year_name} · Semester {row.semester}</span>
                                    <a className={buttonVariants({ variant: "outline", size: "sm" })} href={route("portal.report-card", { academic_year_id: row.academic_year_id, semester: row.semester })}>
                                            <Printer aria-hidden="true" />
                                            Lihat dan cetak
                                        </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title="Tagihan" description={invoices.length === 0 ? "Belum ada tagihan." : `Sisa yang harus dibayar ${rupiah(invoices.reduce((total, row) => total + row.remaining, 0))}.`}>
                    {invoices.length > 0 && (
                        <ul className="space-y-2">
                            {invoices.map((row) => (
                                <li key={row.id} className="rounded-sm border border-border px-3 py-2 text-sm">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-medium">{row.title}{row.period ? ` ${monthLabel(row.period)}` : ""}</span>
                                        <Badge variant={INVOICE_BADGE[row.status]}>{row.status_label}</Badge>
                                    </div>
                                    <p className="mt-1 tabular-nums text-muted-foreground">{rupiah(row.amount)} · jatuh tempo {row.due_on}{row.paid > 0 && row.remaining > 0 ? ` · sisa ${rupiah(row.remaining)}` : ""}</p>
                                    {row.payments.length > 0 && (
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {row.payments.map((item) => (
                                                <a key={item.id} className={buttonVariants({ variant: "outline", size: "sm" })} href={route("portal.receipt", item.id)}><Printer aria-hidden="true" />{item.receipt_number} · {rupiah(item.amount)}</a>
                                            ))}
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title="Jadwal pelajaran" description={`${schedule.length} jam pelajaran.`}>
                    {grouped.size === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            <ClipboardList className="mx-auto mb-2 size-5" aria-hidden="true" />
                            Belum ada jadwal untuk kelas ini.
                        </p>
                    ) : [...grouped.entries()].map(([day, rows]) => (
                        <div key={day} className="mb-5 last:mb-0">
                            <h3 className="mb-2 text-sm font-semibold text-secondary-foreground">{day}</h3>
                            <ul className="space-y-1.5">
                                {rows.map((row) => (
                                    <li key={row.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-sm border border-border px-3 py-2 text-sm">
                                        <span className="tabular-nums text-muted-foreground">{row.starts_at}–{row.ends_at}</span>
                                        <span className="font-medium">{row.subject ?? "—"}</span>
                                        {row.teacher && <span className="text-muted-foreground">· {row.teacher}</span>}
                                        {row.room && <span className="text-muted-foreground">· Ruang {row.room}</span>}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </Panel>
        </SchoolPage>
    );
}

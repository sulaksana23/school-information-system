import type { ReportDocument, ReportSubject } from "@/types/school/report-card";
import { decimal, Identity, Letterhead, longDate, score, Section, Sheet, Signature, TABLE } from "./PrintSheet";

/** Satu lembar rapor (TK sampai SMA/SMK) atau KHS (perguruan tinggi). */
export function ReportCardSheet({ document: report }: { document: ReportDocument }) {
    return (
        <Sheet>
            {report.is_college ? <StudyResult report={report} /> : <SchoolReport report={report} />}
        </Sheet>
    );
}

function SchoolReport({ report }: { report: ReportDocument }) {
    const { student, record, attendance, summary } = report;
    const groups = new Map<string, ReportSubject[]>();
    for (const subject of report.subjects) {
        const key = subject.subject_group ?? "";
        groups.set(key, [...(groups.get(key) ?? []), subject]);
    }
    let number = 0;

    return (
        <>
            <Letterhead school={report.school} title="Laporan Hasil Belajar (Rapor)" />
            <Identity rows={[
                ["Nama", student.name], ["Kelas", report.class_name],
                ["NIS / NISN", [student.student_number, student.nisn].filter(Boolean).join(" / ")], ["Semester", report.semester_label],
                [report.study_program ? "Jurusan" : "Jenis kelamin", report.study_program ?? student.gender_label], ["Tahun ajaran", report.year_name],
            ]} />

            <table className={TABLE}>
                <thead>
                    <tr><th className="w-8">No</th><th>Mata pelajaran</th><th className="w-12">KKM</th><th className="w-14">Nilai</th><th className="w-16">Predikat</th><th className="w-[38%]">Capaian kompetensi</th></tr>
                </thead>
                <tbody>
                    {report.subjects.length === 0 && <tr><td colSpan={6} className="text-center">Belum ada nilai pada semester ini.</td></tr>}
                    {[...groups].map(([group, subjects]) => [
                        group && <tr key={`group-${group}`}><td colSpan={6} className="font-bold">{group}</td></tr>,
                        ...subjects.map((subject) => (
                            <tr key={subject.subject_id}>
                                <td className="text-center">{++number}</td>
                                <td>{subject.subject}</td>
                                <td className="text-center">{score(subject.passing_score)}</td>
                                <td className="text-center font-semibold">{score(subject.average)}</td>
                                <td className="text-center">{subject.predicate ?? "—"}</td>
                                <td>{subject.description ?? "—"}</td>
                            </tr>
                        )),
                    ])}
                </tbody>
                {report.subjects.length > 0 && (
                    <tbody>
                        <tr>
                            <td colSpan={3} className="font-semibold">Rata-rata</td>
                            <td className="text-center font-semibold">{score(summary.average)}</td>
                            <td colSpan={2}>{summary.rank ? `Peringkat ${summary.rank} dari ${summary.class_size} siswa` : ""}</td>
                        </tr>
                    </tbody>
                )}
            </table>

            {(record.spiritual_attitude_label || record.social_attitude_label) && (
                <Section title="Sikap">
                    <table className={TABLE}><tbody>
                        <tr><th scope="row" className="text-left font-normal w-1/3">Spiritual</th><td>{record.spiritual_attitude_label ?? "—"}</td></tr>
                        <tr><th scope="row" className="text-left font-normal">Sosial</th><td>{record.social_attitude_label ?? "—"}</td></tr>
                    </tbody></table>
                </Section>
            )}

            <Section title="Ekstrakurikuler">
                <table className={TABLE}>
                    <thead><tr><th className="w-8">No</th><th className="w-1/3">Kegiatan</th><th className="w-20">Predikat</th><th>Keterangan</th></tr></thead>
                    <tbody>
                        {record.extracurriculars.length === 0 && <tr><td colSpan={4} className="text-center">—</td></tr>}
                        {record.extracurriculars.map((item, index) => (
                            <tr key={`${item.name}-${index}`}><td className="text-center">{index + 1}</td><td>{item.name}</td><td className="text-center">{item.grade ?? "—"}</td><td>{item.note ?? "—"}</td></tr>
                        ))}
                    </tbody>
                </table>
            </Section>

            {record.achievements.length > 0 && (
                <Section title="Prestasi">
                    <ol className="list-decimal border border-black py-1 pl-6">{record.achievements.map((item, index) => <li key={index}>{item}</li>)}</ol>
                </Section>
            )}

            <div className="grid grid-cols-[1fr_2fr] gap-4">
                <Section title="Ketidakhadiran">
                    <table className={TABLE}><tbody>
                        <tr><th scope="row" className="text-left font-normal">Sakit</th><td className="w-20 text-center">{attendance.sick} hari</td></tr>
                        <tr><th scope="row" className="text-left font-normal">Izin</th><td className="text-center">{attendance.excused} hari</td></tr>
                        <tr><th scope="row" className="text-left font-normal">Tanpa keterangan</th><td className="text-center">{attendance.absent} hari</td></tr>
                    </tbody></table>
                </Section>
                <Section title="Catatan wali kelas">
                    <p className="min-h-16 whitespace-pre-line border border-black px-1.5 py-1">{record.homeroom_note}</p>
                </Section>
            </div>

            {report.semester === 2 && (
                <Section title="Keputusan">
                    <p className="border border-black px-1.5 py-1">
                        Berdasarkan hasil belajar semester 1 dan 2, peserta didik dinyatakan: <strong>{record.decision_label ?? "…………………"}</strong>
                    </p>
                </Section>
            )}

            <div className="mt-5 grid break-inside-avoid grid-cols-3 gap-4">
                <Signature heading={"\nOrang tua/wali"} />
                <Signature heading={"Mengetahui,\nKepala sekolah"} name={report.school.headmaster_name} number={report.school.headmaster_number} />
                <Signature heading={`${placeDate(report)}\nWali kelas`} name={report.homeroom_teacher} number={report.homeroom_number} />
            </div>
        </>
    );
}

function StudyResult({ report }: { report: ReportDocument }) {
    const { student, grade_points: points, record, attendance } = report;
    return (
        <>
            <Letterhead school={report.school} title="Kartu Hasil Studi (KHS)" />
            <Identity rows={[
                ["Nama", student.name], ["Tahun akademik", report.year_name],
                ["NIM", student.student_number], ["Semester", report.semester_label],
                ["Program studi", report.study_program], ["Kelas", report.class_name],
            ]} />
            <table className={TABLE}>
                <thead>
                    <tr><th className="w-8">No</th><th className="w-20">Kode</th><th>Mata kuliah</th><th className="w-12">SKS</th><th className="w-16">Nilai</th><th className="w-14">Huruf</th><th className="w-14">Bobot</th><th className="w-20">SKS × bobot</th></tr>
                </thead>
                <tbody>
                    {report.subjects.length === 0 && <tr><td colSpan={8} className="text-center">Belum ada nilai pada semester ini.</td></tr>}
                    {report.subjects.map((subject, index) => (
                        <tr key={subject.subject_id} className="[&>td:not(:nth-child(3))]:text-center">
                            <td>{index + 1}</td><td>{subject.subject_code}</td><td>{subject.subject}</td><td>{subject.credits ?? "—"}</td>
                            <td>{score(subject.average)}</td><td className="font-semibold">{subject.letter ?? "—"}</td><td>{decimal(subject.points, 1)}</td>
                            <td>{subject.credits === null || subject.points === null ? "—" : decimal(subject.credits * subject.points, 1)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {points && (
                <Section title="Ringkasan studi">
                    <table className={TABLE}><tbody>
                        <tr><th scope="row" className="text-left font-normal">SKS semester ini</th><td className="w-24 text-center">{points.credits}</td><th scope="row" className="text-left font-normal">Indeks Prestasi Semester (IPS)</th><td className="w-24 text-center font-semibold">{decimal(points.gpa)}</td></tr>
                        <tr><th scope="row" className="text-left font-normal">Total SKS ditempuh</th><td className="text-center">{points.total_credits}</td><th scope="row" className="text-left font-normal">Indeks Prestasi Kumulatif (IPK)</th><td className="text-center font-semibold">{decimal(points.cumulative_gpa)}</td></tr>
                        <tr><th scope="row" className="text-left font-normal">Kehadiran</th><td colSpan={3}>Hadir {attendance.present} · Sakit {attendance.sick} · Izin {attendance.excused} · Alpa {attendance.absent}</td></tr>
                    </tbody></table>
                </Section>
            )}
            {record.homeroom_note && <Section title="Catatan dosen wali"><p className="whitespace-pre-line border border-black px-1.5 py-1">{record.homeroom_note}</p></Section>}
            <div className="mt-6 grid break-inside-avoid grid-cols-2 gap-4">
                <Signature heading={"Mengetahui,\nPimpinan perguruan tinggi"} name={report.school.headmaster_name} number={report.school.headmaster_number} />
                <Signature heading={`${placeDate(report)}\nDosen wali`} name={report.homeroom_teacher} number={report.homeroom_number} numberLabel="NIDN" />
            </div>
        </>
    );
}

const placeDate = (report: ReportDocument) => `${report.school.city ? `${report.school.city}, ` : ""}${longDate(report.issued_on)}`;

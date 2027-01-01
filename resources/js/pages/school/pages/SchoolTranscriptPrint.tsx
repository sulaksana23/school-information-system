import type { ReactNode } from "react";
import {
    decimal, Identity, Letterhead, longDate, PrintPage, score, Section, Sheet, Signature, TABLE,
} from "@/pages/school/components/PrintSheet";
import type { ReportSchool, ReportStudent, TranscriptCourse } from "@/types/school/report-card";

type Props = {
    school: ReportSchool; student: ReportStudent; study_program: string | null; courses: TranscriptCourse[];
    totals: { credits: number; gpa: number | null; missing_credits: number }; issued_on: string;
};

export default function SchoolTranscriptPrint({ school, student, study_program, courses, totals, issued_on }: Props) {
    return (
        <PrintPage title={`Transkrip ${student.name}`}>
            <Sheet>
                <Letterhead school={school} title="Transkrip Nilai" />
                <Identity rows={[["Nama", student.name], ["Program studi", study_program], ["NIM", student.student_number], ["Tanggal lahir", longDate(student.birth_date)]]} />
                <table className={TABLE}>
                    <thead>
                        <tr><th className="w-8">No</th><th className="w-20">Kode</th><th>Mata kuliah</th><th className="w-32">Periode</th><th className="w-12">SKS</th><th className="w-14">Nilai</th><th className="w-14">Huruf</th><th className="w-14">Bobot</th></tr>
                    </thead>
                    <tbody>
                        {courses.length === 0 && <tr><td colSpan={8} className="text-center">Belum ada nilai.</td></tr>}
                        {courses.map((course, index) => (
                            <tr key={course.subject_id} className="[&>td:not(:nth-child(3))]:text-center">
                                <td>{index + 1}</td><td>{course.subject_code}</td><td>{course.subject}</td>
                                <td>{course.year_name} / {course.semester}</td><td>{course.credits ?? "—"}</td>
                                <td>{score(course.average)}</td><td className="font-semibold">{course.letter}</td><td>{decimal(course.points, 1)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <Section title="Ringkasan">
                    <table className={TABLE}><tbody>
                        <tr><th scope="row" className="text-left font-normal">Total SKS</th><td className="w-24 text-center">{totals.credits}</td><th scope="row" className="text-left font-normal">Indeks Prestasi Kumulatif (IPK)</th><td className="w-24 text-center font-semibold">{decimal(totals.gpa)}</td></tr>
                    </tbody></table>
                    <p className="mt-1">Mata kuliah yang diulang memakai nilai terbaik.</p>
                </Section>
                <div className="mt-6 grid break-inside-avoid grid-cols-2">
                    <span />
                    <Signature heading={`${school.city ? `${school.city}, ` : ""}${longDate(issued_on)}\nPimpinan perguruan tinggi`} name={school.headmaster_name} number={school.headmaster_number} />
                </div>
            </Sheet>
        </PrintPage>
    );
}

SchoolTranscriptPrint.layout = (page: ReactNode) => <>{page}</>;

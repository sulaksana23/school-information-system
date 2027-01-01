import type { ReactNode } from "react";
import { Identity, Letterhead, longDate, PrintPage, Sheet, Signature, TABLE } from "@/pages/school/components/PrintSheet";
import { scheduleText, type CourseSelectionDocument } from "@/types/school/course-selection";

export default function SchoolCourseSelectionPrint(document: CourseSelectionDocument) {
    const { student } = document;
    return (
        <PrintPage title={`KRS ${student.name} - ${document.year_name}`}>
            <Sheet>
                <Letterhead school={document.school} title="Kartu Rencana Studi (KRS)" />
                <Identity rows={[
                    ["Nama", student.name], ["Tahun akademik", document.year_name],
                    ["NIM", student.student_number], ["Semester", document.semester_label],
                    ["Program studi", student.study_program], ["Kelas", student.class_name],
                    ["Status", document.status_label], ["Batas SKS", String(document.credit_limit)],
                ]} />
                <table className={TABLE}>
                    <thead>
                        <tr><th className="w-8">No</th><th className="w-20">Kode</th><th>Mata kuliah</th><th className="w-12">SKS</th><th className="w-20">Kelas</th><th>Dosen</th><th>Jadwal</th></tr>
                    </thead>
                    <tbody>
                        {document.courses.map((course, index) => (
                            <tr key={course.key}>
                                <td className="text-center">{index + 1}</td><td>{course.code}</td><td>{course.subject}</td><td className="text-center">{course.credits ?? "—"}</td>
                                <td>{course.class_name}</td><td>{course.teachers || "—"}</td><td>{scheduleText(course)}</td>
                            </tr>
                        ))}
                        <tr><td colSpan={3} className="font-semibold">Jumlah SKS</td><td className="text-center font-semibold">{document.total_credits}</td><td colSpan={3} /></tr>
                    </tbody>
                </table>
                <div className="mt-6 grid break-inside-avoid grid-cols-2 gap-4">
                    <Signature heading={"Menyetujui,\nDosen wali"} name={student.advisor} />
                    <Signature heading={`${document.school.city ? `${document.school.city}, ` : ""}${longDate(document.printed_on)}\nMahasiswa`} name={student.name} number={student.student_number} numberLabel="NIM" />
                </div>
            </Sheet>
        </PrintPage>
    );
}

SchoolCourseSelectionPrint.layout = (page: ReactNode) => <>{page}</>;

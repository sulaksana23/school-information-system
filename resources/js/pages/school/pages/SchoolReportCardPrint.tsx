import type { ReactNode } from "react";
import { PrintPage } from "@/pages/school/components/PrintSheet";
import { ReportCardSheet } from "@/pages/school/components/ReportCardSheet";
import type { ReportDocument } from "@/types/school/report-card";

export default function SchoolReportCardPrint({ documents }: { documents: ReportDocument[] }) {
    const first = documents[0];
    const kind = first?.is_college ? "KHS" : "Rapor";
    // Judul menjadi nama berkas saat disimpan sebagai PDF.
    const title = !first ? "Rapor"
        : `${kind} ${documents.length === 1 ? first.student.name : first.class_name} - Semester ${first.semester}`;
    return (
        <PrintPage title={title}>
            {documents.length === 0
                ? <p className="py-20 text-center text-sm">Belum ada siswa pada kelas ini.</p>
                : documents.map((document) => <ReportCardSheet key={document.student.id} document={document} />)}
        </PrintPage>
    );
}

SchoolReportCardPrint.layout = (page: ReactNode) => <>{page}</>;

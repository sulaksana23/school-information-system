/** Cermin App\Services\ReportCard\ReportCardServiceImplement::document(). */
export interface ReportSchool {
    name: string | null; logo_url: string | null; npsn: string | null; level: string | null; address: string | null; city: string | null;
    phone: string | null; email: string | null; website: string | null;
    headmaster_name: string | null; headmaster_number: string | null;
}

export interface ReportStudent {
    id: number; name: string; student_number: string; nisn: string | null; gender_label: string;
    birth_date: string | null; status_label: string; address: string | null;
}

export interface ReportAssessment {
    name: string; category: string; category_label: string; date: string | null; score: number | null; max_score: number | null;
    percentage: number | null; note: string | null;
}

export interface ReportSubject {
    subject_id: number; subject: string | null; subject_code: string | null; subject_group: string | null;
    credits: number | null; passing_score: number; average: number | null; predicate: string | null; passed: boolean;
    note: string | null; description: string | null; letter: string | null; points: number | null;
    weights: Record<string, number> | null; missing_categories: string[]; assessments: ReportAssessment[];
}

export interface Extracurricular { name: string; grade: string | null; note: string | null }

export interface ReportRecord {
    spiritual_attitude: string | null; spiritual_attitude_label: string | null;
    social_attitude: string | null; social_attitude_label: string | null;
    homeroom_note: string | null; extracurriculars: Extracurricular[]; achievements: string[];
    decision: string | null; decision_label: string | null; issued_on: string | null; published_at: string | null;
}

export interface ReportDocument {
    school: ReportSchool; student: ReportStudent; is_college: boolean;
    semester: number; semester_label: string; year_name: string; class_id: number; class_name: string; study_program: string | null;
    homeroom_teacher: string | null; homeroom_number: string | null;
    attendance: { present: number; sick: number; excused: number; absent: number; total: number };
    subjects: ReportSubject[];
    summary: { average: number | null; rank: number | null; class_size: number };
    grade_points: {
        credits: number; gpa: number | null; total_credits: number; cumulative_gpa: number | null; missing_credits: number;
    } | null;
    record: ReportRecord; issued_on: string;
}

export interface TranscriptCourse {
    subject_id: number; subject_code: string; subject: string; credits: number | null;
    semester: number; year_name: string; average: number; letter: string; points: number;
}

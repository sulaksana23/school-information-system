import type { ReportSchool } from "./report-card";

/** Cermin App\Enums\CourseSelectionStatus. */
export type CourseSelectionStatus = "draft" | "submitted" | "approved" | "returned";

export interface CourseOffering {
    key: string; school_class_id: number; class_name: string; study_program: string | null;
    subject_id: number; code: string; subject: string; credits: number | null; teachers: string;
    schedule: { day_of_week: number; day_label: string; starts_at: string; ends_at: string; room: string | null }[];
}

export interface CourseSelectionStudent {
    enrollment_id: number; name: string; student_number: string; class_name: string; study_program: string | null; advisor: string | null;
}

export interface CourseSelectionDocument {
    school: ReportSchool; student: CourseSelectionStudent; year_name: string; semester_label: string;
    status: CourseSelectionStatus; status_label: string; courses: CourseOffering[]; total_credits: number; credit_limit: number; printed_on: string;
}

export const COURSE_SELECTION_BADGE: Record<CourseSelectionStatus, "outline" | "warning-outline" | "destructive-outline" | "success-outline"> = {
    draft: "outline", submitted: "warning-outline", approved: "success-outline", returned: "destructive-outline",
};

export const scheduleText = (course: CourseOffering): string =>
    course.schedule.map((slot) => `${slot.day_label} ${slot.starts_at}–${slot.ends_at}${slot.room ? ` (${slot.room})` : ""}`).join(", ") || "Belum dijadwalkan";

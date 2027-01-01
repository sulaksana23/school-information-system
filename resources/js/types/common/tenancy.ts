export type SchoolRole = "admin" | "staff" | "teacher" | "guardian";

/** Sekolah tempat user tergabung (school_memberships). */
export interface TenantSchool {
    id: number
    name: string
    role: SchoolRole
    is_current?: boolean
    /** Jenjang sekolah aktif (App\\Enums\\SchoolLevel); hanya ada pada current_school. */
    level?: string | null
}

/** Shared props `tenant` dari HandleInertiaRequests. */
export interface TenantProps {
    current_school: (Omit<TenantSchool, "is_current"> & { is_current?: boolean }) | null
    schools: TenantSchool[]
}

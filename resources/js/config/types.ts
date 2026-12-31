import type { LucideIcon } from "lucide-react";

export interface MenuLink {
    title: string;
    icon: LucideIcon;
    path: string;
    /** Menu disembunyikan bila pengguna tidak punya permission ini. */
    permission?: string;
}

export interface MenuHeading {
    heading: string;
}

export type MenuConfig = Array<MenuLink | MenuHeading>;

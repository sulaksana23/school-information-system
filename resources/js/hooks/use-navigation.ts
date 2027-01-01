import { useMemo } from "react";
import { usePage } from "@inertiajs/react";
import { EXAMPLE_MENU_SIDEBAR, MENU_SIDEBAR } from "@/config/menu.config";
import type { MenuConfig, MenuLink } from "@/config/types";
import { useSchoolTerms } from "@/lib/school-terms";
import type { PageProps } from "@/types/common/page-props";
import { usePermission } from "@/hooks/use-permission";

export interface MenuSection {
    heading?: string;
    links: MenuLink[];
}

/** Kelompokkan menu per judul; judul tanpa menu yang boleh dilihat ikut hilang. */
function toSections(menu: MenuConfig, isAllowed: (link: MenuLink) => boolean): MenuSection[] {
    const sections: MenuSection[] = [{ links: [] }];

    for (const entry of menu) {
        if ("heading" in entry) sections.push({ heading: entry.heading, links: [] });
        else if (isAllowed(entry)) sections[sections.length - 1].links.push(entry);
    }

    return sections.filter((section) => section.links.length > 0);
}

/** Menu dengan path terpanjang yang mencakup halaman ini, dicocokkan per segmen URL. */
function findActive(links: MenuLink[], path: string): MenuLink | undefined {
    return links
        .filter((link) => path === link.path || path.startsWith(`${link.path}/`))
        .reduce<MenuLink | undefined>((best, link) => (!best || link.path.length > best.path.length ? link : best), undefined);
}

export function useNavigation() {
    const { url, props } = usePage<PageProps>();
    const { hasPermission } = usePermission();
    const t = useSchoolTerms();
    const isCollege = props.tenant?.current_school?.level === "pt";
    const path = url.split(/[?#]/)[0];

    return useMemo(() => {
        const menu = path.startsWith("/example") ? EXAMPLE_MENU_SIDEBAR : MENU_SIDEBAR;
        const sections = toSections(menu, (link) => (!link.permission || hasPermission(link.permission)) && (!link.collegeOnly || isCollege))
            .map((section) => ({
                heading: section.heading && t(section.heading),
                links: section.links.map((link) => ({ ...link, title: t(link.title) })),
            }));

        return { sections, active: findActive(sections.flatMap((section) => section.links), path) };
    }, [path, hasPermission, isCollege, t]);
}

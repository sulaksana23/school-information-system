import { Link, usePage } from "@inertiajs/react";
import type { PageProps } from "@/types/common/page-props";

export const APP_NAME: string = import.meta.env.VITE_APP_NAME || "Sistem Informasi Sekolah";

export function Brand({ compact = false }: { compact?: boolean }) {
    const school = usePage<PageProps>().props.tenant?.current_school?.name;

    return (
        <Link href="/" className="flex min-w-0 items-center gap-3 rounded-md" aria-label={APP_NAME}>
            <img src="/media/app/logo.svg" alt="" className="size-9 shrink-0" />
            {!compact && (
                <span className="grid min-w-0">
                    <span className="truncate text-sm font-semibold">{APP_NAME}</span>
                    {school && <span className="truncate text-xs text-muted-foreground">{school}</span>}
                </span>
            )}
        </Link>
    );
}

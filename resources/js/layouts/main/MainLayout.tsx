import { useEffect, type ReactNode } from "react";
import { usePage } from "@inertiajs/react";
import { showToast } from "@/components/common/alert";
import type { PageProps } from "@/types/common/page-props";
import { APP_NAME } from "./components/Brand";
import { SideNav } from "./components/SideNav";
import { TopBar } from "./components/TopBar";

export function MainLayout({ children }: { children: ReactNode }) {
    const { flash, tenant } = usePage<PageProps>().props;

    useEffect(() => {
        if (flash?.success) showToast("success", flash.success);
        if (flash?.error) showToast("destructive", flash.error);
    }, [flash]);

    return (
        <div className="flex min-h-screen bg-background">
            <SideNav />
            <div className="flex min-w-0 flex-1 flex-col">
                <TopBar />
                <main className="flex-1 py-6">{children}</main>
                <footer className="flex flex-wrap justify-between gap-2 px-4 py-5 text-xs text-muted-foreground lg:px-6 print:hidden">
                    <span>© {new Date().getFullYear()} {tenant?.current_school?.name ?? APP_NAME}</span>
                    <span>{APP_NAME}</span>
                </footer>
            </div>
        </div>
    );
}

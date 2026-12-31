
import { usePage } from "@inertiajs/react";
import { Container } from "@/components/common/container";
import type { PageProps } from "@/types/common/page-props";

export function Footer() {
    const currentYear = new Date().getFullYear();
    const appName = import.meta.env.VITE_APP_NAME || "Sistem Informasi Sekolah";
    const owner = usePage<PageProps>().props.tenant?.current_school?.name ?? appName;

    return (
        <footer className="footer">
            <Container>
                <div className="flex flex-col md:flex-row justify-center md:justify-between items-center gap-3 py-5">
                    <div className="flex order-2 md:order-1  gap-2 font-normal text-sm">
                        <span className="text-muted-foreground">
                            {currentYear} &copy;
                        </span>
                        <span className="text-secondary-foreground">{owner}</span>
                    </div>
                    <span className="order-1 md:order-2 text-sm text-muted-foreground">
                        {appName}
                    </span>
                </div>
            </Container>
        </footer>
    );
}

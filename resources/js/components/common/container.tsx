import type { ReactNode } from "react";
import { cn } from "@/lib/utils";

/** Lebar dan jarak tepi isi halaman. */
export function Container({ children, className }: { children?: ReactNode; className?: string }) {
    return <div data-slot="container" className={cn("mx-auto w-full max-w-screen-2xl px-4 lg:px-6", className)}>{children}</div>;
}

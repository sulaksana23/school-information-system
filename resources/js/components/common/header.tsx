import type { ReactNode } from "react";

/** Judul halaman, keterangan singkat, dan tombol aksinya. */
export default function Header({ title, description, actions }: { title: string; description: string; actions?: ReactNode }) {
    return (
        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div className="grid gap-1.5">
                <h1 className="text-xl font-semibold">{title}</h1>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

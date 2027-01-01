import { Pin } from "lucide-react";
import { Panel } from "@/components/common/SchoolShared";

export type AnnouncementItem = { id: number; title: string; body: string; starts_on: string; is_pinned: boolean };

const LONG_DATE = new Intl.DateTimeFormat("id-ID", { dateStyle: "long", timeZone: "UTC" });

/** Pengumuman yang sedang berlaku; tidak tampil bila kosong. */
export function AnnouncementList({ items }: { items: AnnouncementItem[] }) {
    if (items.length === 0) return null;
    return (
        <Panel title="Pengumuman">
            <ul className="divide-y divide-border">
                {items.map((item) => (
                    <li key={item.id} className="py-3 first:pt-0 last:pb-0">
                        <p className="flex flex-wrap items-center gap-x-2 text-sm">
                            {item.is_pinned && <Pin className="size-4 text-primary" aria-label="Disematkan" />}
                            <span className="font-semibold text-secondary-foreground">{item.title}</span>
                            <span className="text-xs text-muted-foreground">{LONG_DATE.format(new Date(`${item.starts_on}T00:00:00Z`))}</span>
                        </p>
                        <p className="mt-1 max-w-prose whitespace-pre-line break-words text-sm">{item.body}</p>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

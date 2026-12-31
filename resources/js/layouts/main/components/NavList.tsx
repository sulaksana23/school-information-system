import { Link } from "@inertiajs/react";
import { useNavigation } from "@/hooks/use-navigation";
import { cn } from "@/lib/utils";

/** Daftar menu; dipakai sidebar desktop dan panel menu di layar kecil. */
export function NavList({ compact = false, onNavigate }: { compact?: boolean; onNavigate?: () => void }) {
    const { sections, active } = useNavigation();

    return (
        <nav aria-label="Menu utama" className="grid gap-5">
            {sections.map((section, index) => (
                <div key={section.heading ?? index} className="grid gap-1">
                    {section.heading && (compact
                        ? <hr className="mx-2 mb-1 border-border" />
                        : <p className="px-3 pb-1 text-xs font-medium text-muted-foreground">{section.heading}</p>)}
                    {section.links.map((link) => {
                        const isActive = link.path === active?.path;

                        return (
                            <Link
                                key={link.path}
                                href={link.path}
                                onClick={onNavigate}
                                aria-current={isActive ? "page" : undefined}
                                aria-label={compact ? link.title : undefined}
                                title={compact ? link.title : undefined}
                                className={cn(
                                    "flex h-9 items-center gap-3 rounded-md px-3 text-sm transition-colors",
                                    compact && "justify-center px-0",
                                    isActive
                                        ? "bg-brand-soft font-medium text-brand-strong"
                                        : "text-foreground hover:bg-accent",
                                )}
                            >
                                <link.icon className="size-4 shrink-0" />
                                {!compact && <span className="truncate">{link.title}</span>}
                            </Link>
                        );
                    })}
                </div>
            ))}
        </nav>
    );
}

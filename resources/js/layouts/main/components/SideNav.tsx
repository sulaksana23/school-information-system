import { PanelLeftClose, PanelLeftOpen } from "lucide-react";
import { Button } from "@/components/ui/button";
import { useStoredFlag } from "@/hooks/use-stored-flag";
import { cn } from "@/lib/utils";
import { Brand } from "./Brand";
import { NavList } from "./NavList";

export function SideNav() {
    const [compact, setCompact] = useStoredFlag("school.nav.compact");
    const label = compact ? "Lebarkan menu" : "Ciutkan menu";

    return (
        <aside
            className={cn(
                "sticky top-0 hidden h-screen shrink-0 flex-col border-e border-border bg-card lg:flex print:hidden",
                compact ? "w-16" : "w-64",
            )}
        >
            <div className={cn("flex h-16 shrink-0 items-center border-b border-border px-4", compact && "justify-center px-0")}>
                <Brand compact={compact} />
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto p-3 [scrollbar-width:thin]">
                <NavList compact={compact} />
            </div>
            <div className="shrink-0 border-t border-border p-3">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className={cn("w-full", !compact && "justify-start")}
                    aria-label={label}
                    aria-expanded={!compact}
                    title={label}
                    onClick={() => setCompact(!compact)}
                >
                    {compact ? <PanelLeftOpen /> : <PanelLeftClose />}
                    {!compact && label}
                </Button>
            </div>
        </aside>
    );
}

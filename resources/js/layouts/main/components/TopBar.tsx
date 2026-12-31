import { useState } from "react";
import { Menu, Moon, Sun } from "lucide-react";
import { useTheme } from "next-themes";
import { Button } from "@/components/ui/button";
import { Sheet, SheetContent, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import { useNavigation } from "@/hooks/use-navigation";
import { AccountMenu } from "./AccountMenu";
import { Brand } from "./Brand";
import { NavList } from "./NavList";

export function TopBar() {
    const { active } = useNavigation();
    const { resolvedTheme, setTheme } = useTheme();
    const [menuOpen, setMenuOpen] = useState(false);
    const isDark = resolvedTheme === "dark";
    const themeLabel = isDark ? "Pakai tema terang" : "Pakai tema gelap";

    return (
        <header className="sticky top-0 z-10 flex h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-4 lg:px-6 print:hidden">
            <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
                <SheetTrigger asChild>
                    <Button type="button" variant="ghost" size="icon" className="lg:hidden" aria-label="Buka menu">
                        <Menu />
                    </Button>
                </SheetTrigger>
                <SheetContent side="left" className="w-72 gap-0 overflow-y-auto p-4" aria-describedby={undefined}>
                    <SheetTitle className="sr-only">Menu utama</SheetTitle>
                    <div className="mb-5 pe-8"><Brand /></div>
                    <NavList onNavigate={() => setMenuOpen(false)} />
                </SheetContent>
            </Sheet>
            <p className="min-w-0 flex-1 truncate text-sm font-medium">{active?.title}</p>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={themeLabel}
                title={themeLabel}
                onClick={() => setTheme(isDark ? "light" : "dark")}
            >
                {isDark ? <Sun /> : <Moon />}
            </Button>
            <AccountMenu />
        </header>
    );
}

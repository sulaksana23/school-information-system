import type { ReactNode } from "react";
import { ThemeProvider as NextThemesProvider } from "next-themes";
import { TooltipProvider } from "@/components/ui/tooltip";

export function ThemeProvider({ children }: { children: ReactNode }) {
    return (
        <NextThemesProvider attribute="class" defaultTheme="light" disableTransitionOnChange>
            <TooltipProvider delayDuration={0}>{children}</TooltipProvider>
        </NextThemesProvider>
    );
}

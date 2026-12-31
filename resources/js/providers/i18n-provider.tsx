import { createContext, useContext, useEffect, useState, type ReactNode } from "react";
import { DirectionProvider } from "@radix-ui/react-direction";
import { IntlProvider } from "react-intl";
import { LANGUAGES, type Language, type LanguageCode } from "@/i18n/config";

const STORAGE_KEY = "school.language";

const findLanguage = (code: string | null): Language => LANGUAGES.find((item) => item.code === code) ?? LANGUAGES[0];

function readLanguage(): Language {
    try {
        return findLanguage(localStorage.getItem(STORAGE_KEY));
    } catch {
        return LANGUAGES[0];
    }
}

const LanguageContext = createContext<{ language: Language; setLanguage: (code: LanguageCode) => void } | null>(null);

export function useLanguage() {
    const context = useContext(LanguageContext);
    if (!context) throw new Error("useLanguage harus dipakai di dalam I18nProvider");

    return context;
}

export function I18nProvider({ children }: { children: ReactNode }) {
    const [language, setCurrent] = useState(readLanguage);

    useEffect(() => {
        document.documentElement.dir = language.direction;
        document.documentElement.lang = language.code;
    }, [language]);

    const setLanguage = (code: LanguageCode) => {
        setCurrent(findLanguage(code));
        try {
            localStorage.setItem(STORAGE_KEY, code);
        } catch {
            // Pilihan hanya berlaku sampai halaman dimuat ulang.
        }
    };

    return (
        <LanguageContext.Provider value={{ language, setLanguage }}>
            <IntlProvider locale={language.code} messages={language.messages} defaultLocale="id">
                <DirectionProvider dir={language.direction}>{children}</DirectionProvider>
            </IntlProvider>
        </LanguageContext.Provider>
    );
}

import ar from "./messages/ar.json";
import en from "./messages/en.json";
import fr from "./messages/fr.json";
import id from "./messages/id.json";
import zh from "./messages/zh.json";

export const LANGUAGES = [
    { code: "id", label: "Bahasa Indonesia", direction: "ltr", messages: id },
    { code: "en", label: "English", direction: "ltr", messages: en },
    { code: "ar", label: "العربية", direction: "rtl", messages: ar },
    { code: "fr", label: "Français", direction: "ltr", messages: fr },
    { code: "zh", label: "中文", direction: "ltr", messages: zh },
] as const;

export type Language = (typeof LANGUAGES)[number];
export type LanguageCode = Language["code"];

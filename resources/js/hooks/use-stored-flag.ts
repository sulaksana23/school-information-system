import { useState } from "react";

/** Boolean yang diingat di browser ini. Tetap berfungsi bila localStorage diblokir. */
export function useStoredFlag(key: string): [boolean, (value: boolean) => void] {
    const [flag, setFlag] = useState(() => {
        try {
            return localStorage.getItem(key) === "1";
        } catch {
            return false;
        }
    });

    const update = (value: boolean) => {
        setFlag(value);
        try {
            localStorage.setItem(key, value ? "1" : "0");
        } catch {
            // Pilihan hanya berlaku sampai halaman dimuat ulang.
        }
    };

    return [flag, update];
}

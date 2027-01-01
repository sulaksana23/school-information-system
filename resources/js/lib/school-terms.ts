import { usePage } from "@inertiajs/react";
import type { PageProps } from "@/types/common/page-props";

/** Istilah sekolah dan padanannya di perguruan tinggi; frasa panjang didahulukan. */
const COLLEGE_TERMS: [string, string][] = [
    ["mata pelajaran", "mata kuliah"],
    ["jadwal pelajaran", "jadwal kuliah"],
    ["jam pelajaran", "jam kuliah"],
    ["tahun ajaran", "tahun akademik"],
    ["kenaikan kelas", "kenaikan tingkat"],
    ["kepala sekolah", "pimpinan perguruan tinggi"],
    ["wali kelas", "dosen wali"],
    ["nip / id pegawai", "NIDN / ID pegawai"],
    ["siswa", "mahasiswa"],
    ["guru", "dosen"],
    ["mapel", "mata kuliah"],
    ["jurusan", "program studi"],
    ["rapor", "KHS"],
    ["sekolah", "kampus"],
    ["npsn", "Kode PT"],
    ["nis", "NIM"],
];
const PATTERN = new RegExp(`\\b(${COLLEGE_TERMS.map(([term]) => term).join("|")})\\b`, "gi");
const LOOKUP = new Map(COLLEGE_TERMS);

/** Ganti istilah sekolah dengan istilah kampus, huruf besar di awal kata dipertahankan. */
export function toCollegeTerms(text: string): string {
    return text
        .replace("Jurusan / program studi", "Program studi")
        .replace(PATTERN, (match) => {
            const term = LOOKUP.get(match.toLowerCase()) ?? match;
            if (match[0] === match[0].toLowerCase()) return term;
            // "Mata Pelajaran" → "Mata Kuliah", "Mata pelajaran" → "Mata kuliah".
            const everyWord = / [A-Z]/.test(match);
            return term.replace(everyWord ? /\b[a-z]/g : /^[a-z]/, (letter) => letter.toUpperCase());
        });
}

/** Penerjemah istilah menurut jenjang sekolah aktif; selain kampus teks dikembalikan apa adanya. */
export function useSchoolTerms(): (text: string) => string {
    const level = usePage<PageProps>().props.tenant?.current_school?.level;
    return level === "pt" ? toCollegeTerms : (text) => text;
}

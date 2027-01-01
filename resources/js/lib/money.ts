const FORMAT = new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 });

/** Rupiah utuh, mis. 250000 → "Rp 250.000". */
export const rupiah = (value: number): string => FORMAT.format(value).replace(/\u00a0/g, " ");

/** "2026-08" → "Agustus 2026". */
export const monthLabel = (period: string): string =>
    new Intl.DateTimeFormat("id-ID", { month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(`${period}-01T00:00:00Z`));

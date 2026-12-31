const formatDateLong = (d: string | null | undefined): string => {
    if (!d) return "-";
    return new Date(d + "T00:00:00").toLocaleDateString("id-ID", {
        day: "numeric", month: "long", year: "numeric",
    });
}

const formatDateTime = (d: Date | string | null | undefined): string => {
    if (!d) return "-";
    return new Date(d).toLocaleString("id-ID", {
        day: "numeric", month: "short", year: "numeric",
        hour: "2-digit", minute: "2-digit",
    });
}

const calcDuration = (start: string, end: string): number | null => {
    if (!start || !end) return null;
    const diff = Math.round(
        (new Date(end + "T00:00:00").getTime() - new Date(start + "T00:00:00").getTime()) / 86_400_000
    );
    return diff >= 0 ? diff + 1 : null;
}

const RELATIVE_UNITS: Array<[Intl.RelativeTimeFormatUnit, number]> = [
    ["year", 31_536_000], ["month", 2_592_000], ["week", 604_800],
    ["day", 86_400], ["hour", 3_600], ["minute", 60],
];

const formatRelative = (d: Date | string): string => {
    const seconds = Math.round((new Date(d).getTime() - Date.now()) / 1000);
    const formatter = new Intl.RelativeTimeFormat("id", { numeric: "auto" });
    const [unit, size] = RELATIVE_UNITS.find(([, length]) => Math.abs(seconds) >= length) ?? ["second", 1];

    return formatter.format(Math.trunc(seconds / size), unit as Intl.RelativeTimeFormatUnit);
}

export { formatDateLong, formatDateTime, formatRelative, calcDuration }

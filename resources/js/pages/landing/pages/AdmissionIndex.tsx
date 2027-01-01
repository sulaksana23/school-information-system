import { Head, useForm, usePage } from "@inertiajs/react";
import { route } from "ziggy-js";
import { ArrowLeft, CheckCircle2, Info } from "lucide-react";
import { useEffect, type FormEvent, type ReactNode } from "react";
import { type FieldSpec, SchoolField } from "@/components/common/SchoolShared";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Checkbox } from "@/components/ui/checkbox";

type Result = { registration_number: string; name: string; period: string; status: string; status_label: string; note: string | null };
type Props = {
    school: { name: string; logo_url: string | null; phone: string | null; email: string | null; is_college: boolean } | null;
    period: { name: string; year_name: string; closes_on: string; quota: number | null; description: string | null } | null;
    study_programs: string[]; today: string; registered_number: string | null; result: Result | null;
};
type FormData = {
    name: string; nisn: string; gender: string; birth_date: string; previous_school: string; study_program: string;
    guardian_name: string; phone: string; email: string; address: string; consent: boolean; website: string;
};

const LONG_DATE = new Intl.DateTimeFormat("id-ID", { dateStyle: "long", timeZone: "UTC" });

/** Pendaftaran siswa/mahasiswa baru untuk umum, tanpa akun. */
export default function AdmissionIndex({ school, period, study_programs, registered_number, result }: Props) {
    const title = school?.is_college ? "Penerimaan Mahasiswa Baru" : "Penerimaan Peserta Didik Baru";
    return (
        <div className="min-h-screen bg-background text-foreground">
            <Head title={`${title}${school ? ` ${school.name}` : ""}`} />
            <header className="border-b border-border">
                <div className="mx-auto flex max-w-3xl items-center gap-3 px-4 py-4">
                    {school?.logo_url && <img src={school.logo_url} alt="" className="size-12 object-contain" />}
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm text-muted-foreground">{school?.name}</p>
                        <h1 className="text-lg font-semibold">{title}</h1>
                    </div>
                    <a href={route("home")} className="inline-flex items-center gap-1.5 text-sm text-primary hover:underline"><ArrowLeft className="size-4" aria-hidden="true" />Beranda</a>
                </div>
            </header>
            <main className="mx-auto max-w-3xl space-y-4 px-4 py-6">
                {registered_number && (
                    <Alert variant="success">
                        <CheckCircle2 />
                        <AlertDescription>
                            <p>Pendaftaran berhasil. Simpan nomor ini untuk memeriksa hasilnya:</p>
                            <p className="mt-1 text-xl font-bold tracking-wider text-foreground">{registered_number}</p>
                        </AlertDescription>
                    </Alert>
                )}
                {!registered_number && (period && school
                    ? <RegistrationForm period={period} programs={study_programs} college={school.is_college} />
                    : <Alert variant="info"><Info /><AlertDescription>Pendaftaran sedang ditutup.{school?.phone ? ` Hubungi ${school.phone} untuk informasi.` : ""}</AlertDescription></Alert>)}
                <StatusCheck result={result} initial={registered_number ?? ""} />
            </main>
        </div>
    );
}

AdmissionIndex.layout = (page: ReactNode) => page;

function RegistrationForm({ period, programs, college }: { period: NonNullable<Props["period"]>; programs: string[]; college: boolean }) {
    const form = useForm<FormData>({
        name: "", nisn: "", gender: "", birth_date: "", previous_school: "", study_program: "", guardian_name: "", phone: "", email: "", address: "", consent: false, website: "",
    });
    const pageError = usePage<{ errors: Record<string, string> }>().props.errors.record;
    const fields: (FieldSpec & { name: Exclude<keyof FormData, "consent" | "website"> })[] = [
        { name: "name", label: "Nama lengkap", type: "text", required: true },
        { name: "nisn", label: "NISN (10 angka, bila ada)", type: "text" },
        { name: "gender", label: "Jenis kelamin", type: "select", required: true, options: [{ value: "male", label: "Laki-laki" }, { value: "female", label: "Perempuan" }] },
        { name: "birth_date", label: "Tanggal lahir", type: "date", required: true },
        { name: "previous_school", label: "Asal sekolah", type: "text" },
        ...(programs.length > 0 ? [{ name: "study_program" as const, label: college ? "Program studi pilihan" : "Jurusan pilihan", type: "select" as const, options: programs.map((value) => ({ value, label: value })) }] : []),
        { name: "guardian_name", label: "Nama orang tua / wali", type: "text", required: true },
        { name: "phone", label: "Nomor telepon / WhatsApp", type: "text", required: true },
        { name: "email", label: "Email", type: "email" },
        { name: "address", label: "Alamat lengkap", type: "textarea", required: true },
    ];
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route("admission.store"), { onSuccess: () => form.reset() });
    };
    return (
        <Card>
            <CardHeader className="border-b">
                <CardTitle>{period.name}</CardTitle>
                <p className="text-sm text-muted-foreground">
                    Tahun {period.year_name} · ditutup {LONG_DATE.format(new Date(`${period.closes_on}T00:00:00Z`))}{period.quota ? ` · kuota ${period.quota}` : ""}
                </p>
                {period.description && <p className="whitespace-pre-line text-sm">{period.description}</p>}
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    {pageError && <div className="sm:col-span-2"><Alert variant="destructive"><Info /><AlertDescription>{pageError}</AlertDescription></Alert></div>}
                    {fields.map((field) => (
                        <div key={field.name} className={field.type === "textarea" ? "sm:col-span-2" : undefined}>
                            <SchoolField field={field} value={form.data[field.name]} error={form.errors[field.name]} onChange={(value) => form.setData(field.name, String(value))} />
                        </div>
                    ))}
                    <div className="absolute -left-[9999px]" aria-hidden="true">
                        <label>Situs web<input type="text" name="website" tabIndex={-1} autoComplete="off" value={form.data.website} onChange={(event) => form.setData("website", event.target.value)} /></label>
                    </div>
                    <div className="sm:col-span-2">
                        <label className="flex items-start gap-2 text-sm">
                            <Checkbox checked={form.data.consent} onCheckedChange={(value) => form.setData("consent", value === true)} aria-invalid={Boolean(form.errors.consent)} />
                            <span>Data ini benar, dan saya (orang tua/wali bila pendaftar belum dewasa) setuju data dipakai untuk proses penerimaan.</span>
                        </label>
                        {form.errors.consent && <p className="mt-1 text-xs text-destructive">{form.errors.consent}</p>}
                    </div>
                    <div className="sm:col-span-2"><Button type="submit" disabled={form.processing}>{form.processing ? "Mengirim…" : "Kirim pendaftaran"}</Button></div>
                </form>
            </CardContent>
        </Card>
    );
}

function StatusCheck({ result, initial }: { result: Result | null; initial: string }) {
    const form = useForm({ registration_number: initial, birth_date: "" });
    useEffect(() => {
        if (initial) form.setData("registration_number", initial);
    }, [initial]);
    return (
        <Card>
            <CardHeader className="border-b"><CardTitle>Periksa hasil pendaftaran</CardTitle></CardHeader>
            <CardContent className="space-y-4">
                {result && (
                    <div role="status" className="rounded-lg border border-border bg-muted/40 p-4 text-sm">
                        <p className="text-muted-foreground">{result.registration_number} · {result.period}</p>
                        <p className="mt-1 font-semibold">{result.name}: {result.status_label}</p>
                        {result.note && <p className="mt-1 whitespace-pre-line">{result.note}</p>}
                    </div>
                )}
                <form className="grid gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-start" onSubmit={(event) => { event.preventDefault(); form.post(route("admission.status"), { preserveScroll: true }); }}>
                    <SchoolField field={{ name: "registration_number", label: "Nomor pendaftaran", type: "text", required: true }} value={form.data.registration_number} error={form.errors.registration_number} onChange={(value) => form.setData("registration_number", String(value))} />
                    <SchoolField field={{ name: "status_birth_date", label: "Tanggal lahir", type: "date", required: true }} value={form.data.birth_date} error={form.errors.birth_date} onChange={(value) => form.setData("birth_date", String(value))} />
                    <Button type="submit" variant="outline" className="sm:mt-5" disabled={form.processing}>Periksa</Button>
                </form>
            </CardContent>
        </Card>
    );
}

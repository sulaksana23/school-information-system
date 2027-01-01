import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

export type DocumentOption = { value: string; label: string };
export type DocumentFiles = Record<string, File | null>;

/** Pilihan berkas pendaftar; batas ukuran dan jenis diperiksa lagi di server. */
export function DocumentInputs({ id, options, errors, onChange }: {
    id: string; options: DocumentOption[]; errors: Record<string, string | undefined>; onChange: (type: string, file: File | null) => void;
}) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {options.map((item) => {
                const inputId = `${id}-${item.value}`;
                const error = errors[`documents.${item.value}`];
                return (
                    <div key={item.value} className="min-w-0 space-y-1.5">
                        <Label htmlFor={inputId}>{item.label}</Label>
                        <Input id={inputId} type="file" accept=".pdf,.jpg,.jpeg,.png" aria-invalid={Boolean(error)} aria-describedby={error ? `${inputId}-error` : undefined}
                            onChange={(event) => onChange(item.value, event.target.files?.[0] ?? null)} />
                        {error && <p id={`${inputId}-error`} className="text-xs text-destructive">{error}</p>}
                    </div>
                );
            })}
        </div>
    );
}

import type { ReportSchool } from "./report-card";

/** Cermin App\Enums\InvoiceStatus. */
export type InvoiceStatus = "unpaid" | "partial" | "overdue" | "paid";

export interface InvoiceAmounts {
    id: number; title: string; period: string | null; due_on: string; amount: number; paid: number; remaining: number;
    status: InvoiceStatus; status_label: string;
}

export interface Invoice extends InvoiceAmounts { student_name: string; student_number: string; year_name: string }

export interface Payment {
    id: number; receipt_number: string; amount: number; paid_on: string; method_label: string; note: string | null;
}

export interface PortalInvoice extends InvoiceAmounts { payments: Payment[] }

export interface Receipt {
    school: ReportSchool; payment: Payment; received_by: string | null; voided: boolean;
    invoice: { title: string; period: string | null; amount: number; year_name: string };
    student: { name: string; student_number: string };
}

export const INVOICE_BADGE: Record<InvoiceStatus, "outline" | "warning-outline" | "destructive-outline" | "success-outline"> = {
    unpaid: "outline", partial: "warning-outline", overdue: "destructive-outline", paid: "success-outline",
};

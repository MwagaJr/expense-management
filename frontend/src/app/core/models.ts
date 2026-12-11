export type Status = 'draft' | 'submitted' | 'manager_review' | 'finance_review' | 'correction_requested' | 'approved' | 'rejected' | 'reimbursed';
export interface Wrapped<T> { data: T }
export interface Page<T> { data: T[]; total?: number; meta?: { total: number } }
export interface Named { id: number; name: string }

export interface User {
  id: number; name: string; email: string; is_active: boolean; role: string; permissions: string[];
  employee_id: number; employee_number: string; job_title: string | null; department: Named | null; manager: Named | null;
}
export interface Meta {
  base_currency: string; currencies: { code: string; name: string }[]; categories: (Named & { receipt_required_above: string | null })[];
  departments: Named[]; upload: { max_bytes: number; types: string[] }; ai_extraction: boolean;
}
export interface Extraction {
  merchant: string | null; date: string | null; receipt_number: string | null; total: string | null; tax: string | null; currency: string | null;
  items: { description: string; quantity: number | null; amount: string | null }[]; warnings: string[];
}
export interface Receipt {
  id: number; name: string; mime_type: string; status: 'pending' | 'processing' | 'completed' | 'failed'; error: string | null; has_preview: boolean;
  extraction: Extraction | null; extraction_source: 'openai' | 'rules' | null; ocr_confidence: number | null; ocr_text: string | null;
}
export interface Expense {
  id: number; employee: string; category: Named; expense_date: string; merchant: string; receipt_number: string | null; description: string | null;
  amount: string; tax_amount: string | null; currency: string; exchange_rate: string; base_amount: string; status: Status; editable: boolean;
  item_id: number | null; approved_amount: string | null; report: { id: number; number: string } | null; receipts: Receipt[];
}
export interface Flag { code: string; severity: 'warn' | 'block'; message: string; expense_id: number | null }
export interface Report {
  id: number; number: string; title: string; description: string | null; period_start: string; period_end: string; status: Status;
  employee: Named & { department: string }; approver: string | null; items_count: number; total: string; paid: string; outstanding: string;
  flags: Flag[]; submitted_at: string | null; approved_at: string | null; created_at: string;
}
export interface HistoryEntry { id: number; actor: string; stage: string; action: string; from_status: Status; to_status: Status; comment: string | null; round: number; created_at: string }
export interface Payment {
  id: number; amount: string; method: string; payment_reference: string; paid_on: string; notes: string | null; recorded_by: string;
  report?: { id: number; number: string; title: string }; employee?: string;
}
export interface Adjustment {
  id: number; item_id: number; merchant: string; old_amount: string; new_amount: string; reason: string; status: string; created_at: string;
  requested_by: string; decided_by: string | null; can_decide: boolean; employee?: string; report?: { id: number; number: string };
}
export type Ability = 'edit' | 'delete' | 'submit' | 'recall' | 'start_review' | 'decide' | 'comment' | 'reimburse' | 'adjust';
export interface ReportDetail {
  data: Report;
  detail: { expenses: Expense[]; history: HistoryEntry[]; reimbursements: Payment[]; adjustments: Adjustment[]; can: Record<Ability, boolean> };
}
export interface Point { label: string; value: string | number }
export type Figures = Record<string, string | number | Point[]>;
export interface Dashboard { role: string; employee: Figures; manager: Figures | null; finance: Figures | null; admin: Figures | null }
export interface FinancialReport {
  type: string; title: string; subtitle: string; currency: string;
  columns: { key: string; label: string; type: 'text' | 'money' | 'count' }[]; rows: Record<string, string | number>[]; totals: Record<string, string | number | null>;
}
export interface Notice { id: string; title: string; body: string; report_id: number; read: boolean; created_at: string }

export const STATUS: Record<Status, { label: string; tone: string }> = {
  draft: { label: 'Draft', tone: 'plain' }, submitted: { label: 'Submitted', tone: 'info' }, manager_review: { label: 'Manager review', tone: 'info' },
  finance_review: { label: 'Finance review', tone: 'info' }, correction_requested: { label: 'Needs correction', tone: 'warn' }, approved: { label: 'Approved', tone: 'good' },
  rejected: { label: 'Rejected', tone: 'bad' }, reimbursed: { label: 'Reimbursed', tone: 'done' },
};
export const METHODS: Record<string, string> = { bank_transfer: 'Bank transfer', mobile_money: 'Mobile money', payroll: 'Payroll', cheque: 'Cheque', cash: 'Cash' };

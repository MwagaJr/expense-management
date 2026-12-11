import { Component, DestroyRef, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { Api, errorMessage } from '../core/api';
import { Auth } from '../core/auth';
import { Expense, Receipt, Wrapped } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Money, StatusTag, today } from '../shared/format';
import { Icon } from '../shared/icon';

type Form = { category_id: number | null; expense_date: string; merchant: string; receipt_number: string; description: string; amount: string; tax_amount: string; currency: string };

@Component({
  imports: [FormsModule, RouterLink, MatButtonModule, MatFormFieldModule, MatInputModule, MatProgressBarModule, MatSelectModule, Icon, Money, StatusTag],
  templateUrl: './expense-form.html',
  styleUrl: './expense-form.scss',
})
export class ExpenseFormPage {
  private api = inject(Api);
  private router = inject(Router);
  private dialogs = inject(Dialogs);
  auth = inject(Auth);
  id = input.required<string>();

  expense = signal<Expense | null>(null);
  form = signal<Form>(this.blank());
  receipts = signal<Receipt[]>([]);
  selected = signal(0);
  /** Local previews, shown until the server has made its own. */
  private local = new Map<number, string>();
  filled = signal<Set<string>>(new Set());
  uploading = signal(false);
  saving = signal(false);
  dragging = signal(false);
  error = signal('');
  isNew = computed(() => this.id() === 'new');
  locked = computed(() => !this.isNew() && this.expense()?.editable === false);
  current = computed(() => this.receipts()[this.selected()] as Receipt | undefined);
  reading = computed(() => this.receipts().some((r) => r.status === 'pending' || r.status === 'processing'));
  needsReceipt = computed(() => {
    const above = this.auth.meta().categories.find((c) => c.id === this.form().category_id)?.receipt_required_above;
    return above != null && this.form().currency === this.auth.meta().base_currency && Number(this.form().amount) > Number(above) && !this.receipts().length;
  });
  private alive = true;

  constructor() {
    effect(() => { this.id(); untracked(() => this.load()); });
    inject(DestroyRef).onDestroy(() => { this.alive = false; this.local.forEach((u) => URL.revokeObjectURL(u)); });
  }

  set<K extends keyof Form>(key: K, value: Form[K]) {
    this.form.update((f) => ({ ...f, [key]: value }));
    if (this.filled().has(key)) this.filled.update((s) => { const next = new Set(s); next.delete(key); return next; });
  }

  private blank(): Form {
    return { category_id: null, expense_date: today(), merchant: '', receipt_number: '', description: '', amount: '', tax_amount: '', currency: this.auth.meta().base_currency };
  }

  private async load() {
    if (this.id() === 'new') {
      this.expense.set(null); this.form.set(this.blank()); this.receipts.set([]); this.filled.set(new Set()); this.touched.clear();
      return;
    }
    try {
      const { data: e } = await this.api.get<Wrapped<Expense>>(`/expenses/${this.id()}`);
      this.expense.set(e);
      this.receipts.set(e.receipts);
      this.form.set({
        category_id: e.category.id, expense_date: e.expense_date, merchant: e.merchant, receipt_number: e.receipt_number ?? '', description: e.description ?? '',
        amount: e.amount, tax_amount: e.tax_amount ?? '', currency: e.currency,
      });
    } catch (e) {
      this.error.set(errorMessage(e));
    }
  }

  previewUrl(r: Receipt): string | null {
    return r.has_preview ? this.api.url(`/receipts/${r.id}/preview`) : (this.local.get(r.id) ?? null);
  }
  fileUrl = (r: Receipt) => this.api.url(`/receipts/${r.id}/file`);

  drop(event: DragEvent) {
    event.preventDefault();
    this.dragging.set(false);
    this.upload(event.dataTransfer?.files[0]);
  }

  pick(event: Event) {
    const input = event.target as HTMLInputElement;
    this.upload(input.files?.[0]);
    input.value = '';
  }

  async upload(file?: File) {
    if (!file) return;
    const rules = this.auth.meta().upload;
    if (!rules.types.includes(file.type)) return this.error.set('Use a JPG, PNG or PDF file.');
    if (file.size > rules.max_bytes) return this.error.set('The file is larger than 10 MB.');

    this.error.set('');
    this.uploading.set(true);
    try {
      const body = new FormData();
      body.append('file', file);
      const { data } = await this.api.post<Wrapped<Receipt>>('/receipts', body);
      if (file.type !== 'application/pdf') this.local.set(data.id, URL.createObjectURL(file));
      this.receipts.update((list) => [...list, data]);
      this.selected.set(this.receipts().length - 1);
      this.poll(data.id);
    } catch (e) {
      this.error.set(errorMessage(e));
    } finally {
      this.uploading.set(false);
    }
  }

  private async poll(id: number) {
    for (let i = 0; i < 160 && this.alive && this.receipts().some((r) => r.id === id); i++) {
      await new Promise((r) => setTimeout(r, 1500));
      try {
        const { data } = await this.api.get<Wrapped<Receipt>>(`/receipts/${id}`);
        this.receipts.update((list) => list.map((r) => (r.id === id ? data : r)));
        if (data.status === 'completed') return this.prefill(data);
        if (data.status === 'failed') return;
      } catch { /* Try again. */ }
    }
  }

  /** Fills in only what the employee has not typed, and marks it so they check it. */
  private prefill(r: Receipt) {
    const x = r.extraction;
    if (!x) return;
    const read: Partial<Form> = { merchant: x.merchant ?? '', expense_date: x.date ?? '', receipt_number: x.receipt_number ?? '', amount: x.total ?? '', tax_amount: x.tax ?? '', currency: x.currency ?? '' };
    const blank = this.blank();
    const marked = new Set(this.filled());
    this.form.update((f) => {
      const next = { ...f } as Record<string, unknown>;
      for (const [key, value] of Object.entries(read)) {
        const now = f[key as keyof Form];
        if (value && (now === '' || (!this.expense() && !this.touched.has(key) && now === blank[key as keyof Form]))) { next[key] = value; marked.add(key); }
      }
      return next as Form;
    });
    this.filled.set(marked);
  }
  touched = new Set<string>();

  async retry(r: Receipt) {
    try {
      const { data } = await this.api.post<Wrapped<Receipt>>(`/receipts/${r.id}/retry`);
      this.receipts.update((list) => list.map((x) => (x.id === r.id ? data : x)));
      this.poll(r.id);
    } catch (e) { this.dialogs.fail(e); }
  }

  removeReceipt(r: Receipt) {
    const attached = this.expense()?.receipts.some((x) => x.id === r.id);
    this.receipts.update((list) => list.filter((x) => x.id !== r.id));
    this.selected.set(0);
    if (!attached) this.api.delete(`/receipts/${r.id}`).catch(() => undefined);
  }

  async save(another = false) {
    this.saving.set(true);
    this.error.set('');
    const f = this.form();
    const body = { ...f, receipt_number: f.receipt_number || null, description: f.description || null, tax_amount: f.tax_amount || null, amount: f.amount.replace(/,/g, ''), receipt_ids: this.receipts().map((r) => r.id) };
    try {
      if (this.isNew()) await this.api.post('/expenses', body);
      else await this.api.put(`/expenses/${this.id()}`, body);
      this.dialogs.say('Expense saved');
      if (another) this.load();
      else {
        const report = this.expense()?.report;
        await this.router.navigate(report ? ['/reports', report.id] : ['/expenses']);
      }
    } catch (e) {
      this.error.set(errorMessage(e));
    } finally {
      this.saving.set(false);
    }
  }

  async remove() {
    const done = await this.dialogs.form({ title: 'Delete this expense?', message: 'Its receipts are deleted too. This cannot be undone.', action: 'Delete', danger: true, submit: () => this.api.delete(`/expenses/${this.id()}`) });
    if (done) this.router.navigateByUrl('/expenses');
  }
}

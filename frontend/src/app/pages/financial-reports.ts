import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Api, errorMessage } from '../core/api';
import { Auth } from '../core/auth';
import { FinancialReport, Wrapped } from '../core/models';
import { Chart } from '../shared/chart';
import { Money, today } from '../shared/format';
import { Icon } from '../shared/icon';

@Component({
  imports: [FormsModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatSelectModule, Chart, Money, Icon],
  template: `
    <div class="page">
      <div class="page-head"><h1>Financial reports</h1>
        <div class="actions"><a matButton="outlined" [href]="href('pdf')"><app-icon name="download" [size]="18" />PDF</a><a matButton="outlined" [href]="href('xlsx')"><app-icon name="download" [size]="18" />Excel</a></div>
      </div>
      <div class="filters">
        <mat-form-field appearance="outline"><mat-label>Report</mat-label><mat-select [(ngModel)]="type" (ngModelChange)="load()">@for (t of types; track t[0]) { <mat-option [value]="t[0]">{{ t[1] }}</mat-option> }</mat-select></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>From</mat-label><input matInput type="date" [(ngModel)]="from" (ngModelChange)="load()" /></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>To</mat-label><input matInput type="date" [(ngModel)]="to" (ngModelChange)="load()" /></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>Department</mat-label><mat-select [(ngModel)]="department" (ngModelChange)="load()"><mat-option value="">All</mat-option>@for (d of auth.meta().departments; track d.id) { <mat-option [value]="d.id">{{ d.name }}</mat-option> }</mat-select></mat-form-field>
      </div>
      @if (error()) { <div class="notice bad">{{ error() }}</div> }
      @if (report(); as r) {
        <div class="stack">
          @if (points().length) { <app-chart [heading]="r.title" [data]="points()" [kind]="r.type === 'monthly' ? 'columns' : 'bars'" /> }
          <section class="panel"><div class="table-wrap"><table class="grid">
            <thead><tr>@for (c of r.columns; track c.key) { <th [class.right]="c.type !== 'text'">{{ c.label }}</th> }</tr></thead>
            <tbody>
              @for (row of r.rows; track $index) { <tr>@for (c of r.columns; track c.key) { <td [class.right]="c.type !== 'text'" [class.num]="c.type !== 'text'">{{ c.type === 'money' ? (row[c.key] | money) : row[c.key] }}</td> }</tr> }
              @empty { <tr><td class="empty" [attr.colspan]="r.columns.length">Nothing in this period.</td></tr> }
            </tbody>
            @if (r.rows.length) { <tfoot><tr>@for (c of r.columns; track c.key; let first = $first) { <td [class.right]="c.type !== 'text'" [class.num]="c.type !== 'text'">{{ first ? 'Total' : c.type === 'money' ? (r.totals[c.key] | money) : r.totals[c.key] }}</td> }</tr></tfoot> }
          </table></div></section>
          <p class="muted small">{{ r.type === 'reimbursement' ? 'Payments by the date they were made.' : 'Expenses on approved and reimbursed reports, by the date of the expense.' }}@if (!auth.can('analytics.org')) { Only reports you approve are included. }</p>
        </div>
      }
    </div>`,
})
export class FinancialReportsPage {
  private api = inject(Api);
  auth = inject(Auth);
  types = Object.entries({ monthly: 'By month', department: 'By department', employee: 'By employee', category: 'By category', reimbursement: 'Reimbursements' });
  type = signal('monthly');
  from = signal(`${Number(today().slice(0, 4)) - 1}${today().slice(4, 8)}01`);
  to = signal(today());
  department = signal<number | ''>('');
  report = signal<FinancialReport | null>(null);
  error = signal('');
  points = computed(() => {
    const r = this.report();
    return !r || r.type === 'reimbursement' ? [] : r.rows.slice(0, 15).map((row) => ({ label: String(row[r.columns[0].key]), value: row['total'] }));
  });
  private latest = 0;

  constructor() { this.load(); }

  private query = () => ({ from: this.from(), to: this.to(), department_id: this.department() });
  href = (format: string) => this.api.url(`/financial-reports/${this.type()}/export`, { ...this.query(), format });

  async load() {
    const mine = ++this.latest;
    if (!this.from() || !this.to()) return;
    try {
      const { data } = await this.api.get<Wrapped<FinancialReport>>(`/financial-reports/${this.type()}`, this.query());
      if (mine !== this.latest) return;
      this.report.set(data);
      this.error.set('');
    } catch (e) {
      this.error.set(errorMessage(e));
    }
  }
}

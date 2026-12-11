import { Component, effect, inject, input, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { Api } from '../core/api';
import { Auth } from '../core/auth';
import { Expense, Page, STATUS } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day, Money, StatusTag } from '../shared/format';
import { Icon } from '../shared/icon';

@Component({
  imports: [FormsModule, RouterLink, MatButtonModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, MatSelectModule, Day, Money, StatusTag, Icon],
  template: `
    <div class="page">
      <div class="page-head"><h1>Expenses</h1><a matButton="outlined" routerLink="/reports/new/edit"><app-icon name="folder" />New report</a></div>
      <div class="filters">
        <mat-form-field appearance="outline" class="wide"><mat-label>Search merchant, note or receipt no.</mat-label><input matInput [(ngModel)]="f.search" (ngModelChange)="typed()" /></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>Category</mat-label><mat-select [(ngModel)]="f.category_id" (ngModelChange)="reset()"><mat-option value="">All</mat-option>@for (c of auth.meta().categories; track c.id) { <mat-option [value]="c.id">{{ c.name }}</mat-option> }</mat-select></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>Status</mat-label><mat-select [(ngModel)]="f.status" (ngModelChange)="reset()"><mat-option value="">All</mat-option>@for (s of statuses; track s[0]) { <mat-option [value]="s[0]">{{ s[1].label }}</mat-option> }</mat-select></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>From</mat-label><input matInput type="date" [(ngModel)]="f.from" (ngModelChange)="reset()" /></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>To</mat-label><input matInput type="date" [(ngModel)]="f.to" (ngModelChange)="reset()" /></mat-form-field>
      </div>
      <section class="panel">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th class="wide-only">Date</th><th>Merchant</th><th class="wide-only">Category</th><th class="wide-only">Report</th><th>Status</th><th class="right">Amount</th><th class="right wide-only">In {{ auth.meta().base_currency }}</th></tr></thead>
          <tbody>
            @for (e of rows(); track e.id) {
              <tr>
                <td class="nowrap wide-only">{{ e.expense_date | day }}</td>
                <td><a [routerLink]="['/expenses', e.id]">{{ e.merchant }}</a> @if (e.receipts.length) { <app-icon class="muted clip" name="receipt" [size]="15" title="Has a receipt" /> } <span class="muted small phone-only">{{ e.expense_date | day }}</span>@if (e.description) { <span class="muted small">{{ e.description }}</span> }</td>
                <td class="wide-only">{{ e.category.name }}</td>
                <td class="wide-only">@if (e.report; as r) { <a [routerLink]="['/reports', r.id]">{{ r.number }}</a> }</td>
                <td><app-status [status]="e.status" /></td>
                <td class="right num nowrap">{{ e.amount | money: e.currency }}</td>
                <td class="right num nowrap wide-only">{{ e.base_amount | money }}</td>
              </tr>
            } @empty { <tr><td colspan="7" class="empty">{{ loading() ? 'Loading…' : 'No expenses found.' }}</td></tr> }
          </tbody>
        </table></div>
        <mat-paginator [length]="total()" [pageIndex]="page - 1" [pageSize]="25" hidePageSize (page)="page = $event.pageIndex + 1; load()" />
      </section>
    </div>`,
  styles: '.clip { vertical-align: -3px; margin-left: 4px; }',
})
export class ExpensesPage {
  private api = inject(Api);
  private dialogs = inject(Dialogs);
  auth = inject(Auth);
  status = input<string>();
  statuses = Object.entries(STATUS);
  rows = signal<Expense[]>([]);
  total = signal(0);
  loading = signal(true);
  f = { search: '', category_id: '', status: '', from: '', to: '' };
  page = 1;
  private timer?: ReturnType<typeof setTimeout>;
  private latest = 0;

  constructor() {
    effect(() => { this.f.status = this.status() ?? ''; untracked(() => this.reset()); });
  }
  typed() { clearTimeout(this.timer); this.timer = setTimeout(() => this.reset(), 300); }
  reset() { this.page = 1; this.load(); }

  async load() {
    const mine = ++this.latest;
    try {
      const r = await this.api.get<Page<Expense>>('/expenses', { ...this.f, page: this.page });
      if (mine !== this.latest) return; // A newer search has started.
      this.rows.set(r.data);
      this.total.set(r.meta!.total);
    } catch (e) {
      this.dialogs.fail(e);
    }
    this.loading.set(false);
  }
}

import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { Api, errorMessage } from '../core/api';
import { Expense, Page, ReportDetail } from '../core/models';
import { Day, Money, monthStart, today } from '../shared/format';
import { Icon } from '../shared/icon';

@Component({
  imports: [FormsModule, RouterLink, MatButtonModule, MatCheckboxModule, MatFormFieldModule, MatInputModule, Day, Money, Icon],
  template: `
    <div class="page">
      <div class="page-head"><h1>{{ id() === 'new' ? 'New report' : 'Edit report' }}</h1></div>
      <form #form="ngForm" class="stack" (ngSubmit)="save()">
        @if (error()) { <div class="notice bad" role="alert"><app-icon name="error" [size]="18" />{{ error() }}</div> }
        <section class="panel fields">
          <mat-form-field appearance="outline" class="wide"><mat-label>Title</mat-label><input matInput name="title" required maxlength="255" [(ngModel)]="title" /></mat-form-field>
          <mat-form-field appearance="outline"><mat-label>Period from</mat-label><input matInput type="date" name="start" required [(ngModel)]="start" /></mat-form-field>
          <mat-form-field appearance="outline"><mat-label>Period to</mat-label><input matInput type="date" name="end" required [min]="start()" [(ngModel)]="end" /></mat-form-field>
          <mat-form-field appearance="outline" class="wide"><mat-label>Description (optional)</mat-label><textarea matInput rows="2" name="description" maxlength="2000" [(ngModel)]="description"></textarea></mat-form-field>
        </section>
        <section class="panel">
          <div class="panel-head"><h2>Expenses on this report</h2><span class="num">{{ chosen().size }} selected, {{ total() | money }}</span></div>
          <div class="table-wrap"><table class="grid">
            <tbody>
              @for (e of expenses(); track e.id) {
                <tr>
                  <td class="check"><mat-checkbox [name]="'e' + e.id" [checked]="chosen().has(e.id)" (change)="toggle(e.id)" [aria-label]="e.merchant" /></td>
                  <td class="nowrap">{{ e.expense_date | day }}</td><td>{{ e.merchant }}<span class="muted small">{{ e.category.name }}</span></td>
                  <td class="right num nowrap">{{ e.amount | money: e.currency }}</td><td class="right num nowrap">{{ e.base_amount | money }}</td>
                </tr>
              } @empty { <tr><td class="empty">@if (loading()) { Loading… } @else { You have no expenses waiting to be claimed. <a routerLink="/expenses/new">Add one</a>. }</td></tr> }
            </tbody>
          </table></div>
        </section>
        <div class="actions"><button matButton="filled" type="submit" [disabled]="busy() || form.invalid || !title().trim()">Save report</button><a matButton [routerLink]="id() === 'new' ? '/reports' : ['/reports', id()]">Cancel</a></div>
      </form>
    </div>`,
  styles: '.fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 4px 14px; padding: 20px 20px 4px; } .wide { grid-column: 1 / -1; } .check { width: 1%; padding-right: 0 !important; }',
})
export class ReportFormPage {
  private api = inject(Api);
  private router = inject(Router);
  id = input.required<string>();
  title = signal('');
  description = signal('');
  start = signal(monthStart());
  end = signal(today());
  expenses = signal<Expense[]>([]);
  chosen = signal<Set<number>>(new Set());
  busy = signal(false);
  loading = signal(true);
  error = signal('');
  total = computed(() => this.expenses().filter((e) => this.chosen().has(e.id)).reduce((sum, e) => sum + Math.round(Number(e.base_amount) * 100), 0) / 100);

  constructor() {
    effect(() => { this.id(); untracked(() => this.load()); });
  }

  private async load() {
    try {
      const free = (await this.api.get<Page<Expense>>('/expenses', { unreported: 1, per_page: 200 })).data;
      if (this.id() !== 'new') {
        const { data: r, detail } = await this.api.get<ReportDetail>(`/reports/${this.id()}`);
        this.title.set(r.title); this.description.set(r.description ?? ''); this.start.set(r.period_start); this.end.set(r.period_end);
        this.expenses.set([...detail.expenses, ...free]);
        this.chosen.set(new Set(detail.expenses.map((e) => e.id)));
      } else {
        this.expenses.set(free);
        this.chosen.set(new Set(free.map((e) => e.id)));
        const dates = free.map((e) => e.expense_date).sort();
        if (dates.length) { this.start.set(dates[0]); this.end.set(dates[dates.length - 1] > today() ? dates[dates.length - 1] : today()); }
      }
    } catch (e) {
      this.error.set(errorMessage(e));
    }
    this.loading.set(false);
  }

  toggle(id: number) {
    this.chosen.update((s) => { const next = new Set(s); next.has(id) ? next.delete(id) : next.add(id); return next; });
  }

  async save() {
    this.busy.set(true);
    this.error.set('');
    const body = { title: this.title(), description: this.description() || null, period_start: this.start(), period_end: this.end(), expense_ids: [...this.chosen()] };
    try {
      const { data } = this.id() === 'new' ? await this.api.post<ReportDetail>('/reports', body) : await this.api.put<ReportDetail>(`/reports/${this.id()}`, body);
      await this.router.navigate(['/reports', data.id]);
    } catch (e) {
      this.error.set(errorMessage(e));
      this.busy.set(false);
    }
  }
}

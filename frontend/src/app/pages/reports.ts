import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { Api } from '../core/api';
import { Auth } from '../core/auth';
import { Page, Report, STATUS } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day, Money, StatusTag } from '../shared/format';
import { Icon } from '../shared/icon';

/** One list for three jobs: my reports, the approval queue, and everything I may see. */
@Component({
  imports: [FormsModule, RouterLink, MatButtonModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, MatSelectModule, Day, Money, StatusTag, Icon],
  template: `
    <div class="page">
      <div class="page-head"><h1>{{ titles[scope()] }}</h1>
        @if (scope() === 'mine') { <a matButton="outlined" routerLink="/reports/new/edit"><app-icon name="plus" />New report</a> }
      </div>
      <div class="filters">
        <mat-form-field appearance="outline" class="wide"><mat-label>{{ scope() === 'mine' ? 'Search title or number' : 'Search title, number or employee' }}</mat-label><input matInput [(ngModel)]="f.search" (ngModelChange)="typed()" /></mat-form-field>
        @if (scope() !== 'awaiting') {
          <mat-form-field appearance="outline"><mat-label>Status</mat-label><mat-select [(ngModel)]="f.status" (ngModelChange)="reset()"><mat-option value="">All</mat-option>@for (s of statuses; track s[0]) { <mat-option [value]="s[0]">{{ s[1].label }}</mat-option> }</mat-select></mat-form-field>
        }
        @if (scope() !== 'mine') {
          <mat-form-field appearance="outline"><mat-label>Department</mat-label><mat-select [(ngModel)]="f.department_id" (ngModelChange)="reset()"><mat-option value="">All</mat-option>@for (d of auth.meta().departments; track d.id) { <mat-option [value]="d.id">{{ d.name }}</mat-option> }</mat-select></mat-form-field>
        }
      </div>
      <section class="panel">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>Report</th>@if (others()) { <th>Employee</th> }<th class="wide-only">Period</th><th>Status</th><th class="wide-only">Submitted</th><th class="right">Total</th></tr></thead>
          <tbody>
            @for (r of rows(); track r.id) {
              <tr>
                <td><a [routerLink]="['/reports', r.id]">{{ r.title }}</a><span class="muted small">{{ r.number }} · {{ r.items_count }} {{ r.items_count === 1 ? 'expense' : 'expenses' }}@if (r.flags.length && others()) {<span class="flag"><app-icon name="warning" [size]="14" />{{ r.flags.length }}</span>}</span></td>
                @if (others()) { <td>{{ r.employee.name }}<span class="muted small">{{ r.employee.department }}</span></td> }
                <td class="nowrap wide-only">{{ r.period_start | day }} – {{ r.period_end | day }}</td>
                <td><app-status [status]="r.status" /></td>
                <td class="nowrap wide-only">{{ r.submitted_at | day }}</td>
                <td class="right num nowrap">{{ r.total | money }}</td>
              </tr>
            } @empty { <tr><td colspan="6" class="empty">{{ loading() ? 'Loading…' : scope() === 'awaiting' ? 'Nothing is waiting for you.' : 'No reports found.' }}</td></tr> }
          </tbody>
        </table></div>
        <mat-paginator [length]="total()" [pageIndex]="page - 1" [pageSize]="25" hidePageSize (page)="page = $event.pageIndex + 1; load()" />
      </section>
    </div>`,
  styles: '.flag { display: inline-flex; align-items: center; gap: 2px; margin-left: 8px; color: var(--warn); }',
})
export class ReportsPage {
  private api = inject(Api);
  private dialogs = inject(Dialogs);
  auth = inject(Auth);
  scope = input.required<'mine' | 'awaiting' | 'all'>();
  status = input<string>();
  titles = { mine: 'My reports', awaiting: 'Approvals', all: 'All reports' };
  statuses = Object.entries(STATUS);
  others = computed(() => this.scope() !== 'mine');
  rows = signal<Report[]>([]);
  total = signal(0);
  loading = signal(true);
  f = { search: '', status: '', department_id: '' };
  page = 1;
  private timer?: ReturnType<typeof setTimeout>;
  private latest = 0;

  constructor() {
    effect(() => {
      this.scope();
      this.f = { search: '', status: this.status() ?? '', department_id: '' };
      untracked(() => { this.rows.set([]); this.loading.set(true); this.reset(); });
    });
  }
  typed() { clearTimeout(this.timer); this.timer = setTimeout(() => this.reset(), 300); }
  reset() { this.page = 1; this.load(); }

  async load() {
    const mine = ++this.latest;
    try {
      const r = await this.api.get<Page<Report>>('/reports', { scope: this.scope(), ...this.f, page: this.page });
      if (mine !== this.latest) return;
      this.rows.set(r.data);
      this.total.set(r.meta!.total);
    } catch (e) {
      this.dialogs.fail(e);
    }
    this.loading.set(false);
  }
}

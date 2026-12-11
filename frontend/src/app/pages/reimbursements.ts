import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatButtonModule } from '@angular/material/button';
import { MatPaginatorModule } from '@angular/material/paginator';
import { MatTabsModule } from '@angular/material/tabs';
import { Api } from '../core/api';
import { METHODS, Page, Payment, Report } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day, Money } from '../shared/format';

@Component({
  imports: [FormsModule, RouterLink, MatButtonModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, MatTabsModule, Day, Money],
  template: `
    <div class="page">
      <div class="page-head"><h1>Reimbursements</h1></div>
      <mat-tab-group animationDuration="0" mat-stretch-tabs="false">
        <mat-tab label="To pay ({{ dueTotal() }})">
          <section class="panel tab">
            <div class="table-wrap"><table class="grid">
              <thead><tr><th>Report</th><th>Employee</th><th>Approved</th><th class="right">Total</th><th class="right">Paid</th><th class="right">Outstanding</th><th></th></tr></thead>
              <tbody>
                @for (r of due(); track r.id) {
                  <tr><td><a [routerLink]="['/reports', r.id]">{{ r.title }}</a><span class="muted small">{{ r.number }}</span></td><td>{{ r.employee.name }}</td><td class="nowrap">{{ r.approved_at | day }}</td>
                    <td class="right num">{{ r.total | money }}</td><td class="right num">{{ r.paid | money }}</td><td class="right num"><strong>{{ r.outstanding | money }}</strong></td><td class="right"><a matButton="outlined" [routerLink]="['/reports', r.id]">Open to pay</a></td></tr>
                } @empty { <tr><td colspan="7" class="empty">Nothing to pay.</td></tr> }
              </tbody>
            </table></div>
            <mat-paginator [length]="dueTotal()" [pageSize]="25" hidePageSize (page)="loadDue($event.pageIndex + 1)" />
          </section>
        </mat-tab>
        <mat-tab label="Payments made">
          <div class="filters tab"><mat-form-field appearance="outline" class="wide"><mat-label>Search reference, report or employee</mat-label><input matInput [(ngModel)]="search" (ngModelChange)="typed()" /></mat-form-field></div>
          <section class="panel">
            <div class="table-wrap"><table class="grid">
              <thead><tr><th>Paid on</th><th>Reference</th><th>Report</th><th>Employee</th><th>Method</th><th>Recorded by</th><th class="right">Amount</th></tr></thead>
              <tbody>
                @for (p of paid(); track p.id) {
                  <tr><td class="nowrap">{{ p.paid_on | day }}</td><td>{{ p.payment_reference }}</td><td><a [routerLink]="['/reports', p.report!.id]">{{ p.report!.number }}</a></td><td>{{ p.employee }}</td><td>{{ methods[p.method] }}</td><td>{{ p.recorded_by }}</td><td class="right num">{{ p.amount | money }}</td></tr>
                } @empty { <tr><td colspan="7" class="empty">No payments found.</td></tr> }
              </tbody>
            </table></div>
            <mat-paginator [length]="paidTotal()" [pageSize]="25" hidePageSize (page)="loadPaid($event.pageIndex + 1)" />
          </section>
        </mat-tab>
      </mat-tab-group>
    </div>`,
  styles: '.tab { margin-top: 16px; }',
})
export class ReimbursementsPage {
  private api = inject(Api);
  private dialogs = inject(Dialogs);
  methods = METHODS;
  due = signal<Report[]>([]);
  dueTotal = signal(0);
  paid = signal<Payment[]>([]);
  paidTotal = signal(0);
  search = '';
  private timer?: ReturnType<typeof setTimeout>;

  constructor() { this.loadDue(); this.loadPaid(); }
  typed() { clearTimeout(this.timer); this.timer = setTimeout(() => this.loadPaid(), 300); }

  loadDue = (page = 1) => this.api.get<Page<Report>>('/reports', { scope: 'all', status: 'approved', page }).then((r) => { this.due.set(r.data); this.dueTotal.set(r.meta!.total); }, this.dialogs.fail);
  loadPaid = (page = 1) => this.api.get<Page<Payment>>('/reimbursements', { search: this.search, page }).then((r) => { this.paid.set(r.data); this.paidTotal.set(r.total!); }, this.dialogs.fail);
}

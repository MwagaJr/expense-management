import { Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatPaginatorModule } from '@angular/material/paginator';
import { Api } from '../core/api';
import { Adjustment, Page } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day, Money } from '../shared/format';

@Component({
  imports: [RouterLink, MatButtonModule, MatPaginatorModule, Day, Money],
  template: `
    <div class="page">
      <div class="page-head"><div><h1>Adjustments</h1><p class="muted">Changes to approved amounts. Finance requests them and an administrator authorizes them.</p></div></div>
      <section class="panel">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>Report</th><th>Expense</th><th>Change</th><th>Requested</th><th></th></tr></thead>
          <tbody>
            @for (a of rows(); track a.id) {
              <tr><td><a [routerLink]="['/reports', a.report!.id]">{{ a.report!.number }}</a><span class="muted small">{{ a.employee }}</span></td><td>{{ a.merchant }}<span class="muted small">{{ a.reason }}</span></td>
                <td class="num nowrap">{{ a.old_amount | money }} → {{ a.new_amount | money }}</td><td>{{ a.requested_by }}<span class="muted small">{{ a.created_at | day }}</span></td>
                <td class="right nowrap">@if (a.can_decide) { <button matButton (click)="decide(a, false)">Decline</button><button matButton="filled" (click)="decide(a, true)">Authorize</button> } @else { <span class="tag" [class]="a.status === 'approved' ? 'good' : a.status === 'declined' ? 'bad' : 'info'">{{ a.status === 'approved' ? 'Authorized' : a.status === 'declined' ? 'Declined' : 'Pending' }}</span> }</td></tr>
            } @empty { <tr><td colspan="5" class="empty">No adjustments have been requested. Finance requests them from an approved report.</td></tr> }
          </tbody>
        </table></div>
        <mat-paginator [length]="total()" [pageSize]="25" hidePageSize (page)="load($event.pageIndex + 1)" />
      </section>
    </div>`,
})
export class AdjustmentsPage {
  private api = inject(Api);
  private dialogs = inject(Dialogs);
  rows = signal<Adjustment[]>([]);
  total = signal(0);
  constructor() { this.load(); }
  load = (page = 1) => this.api.get<Page<Adjustment>>('/adjustments', { page }).then((r) => { this.rows.set(r.data); this.total.set(r.total!); }, this.dialogs.fail);

  decide = (a: Adjustment, approve: boolean) => this.dialogs.form({
    title: approve ? 'Authorize this adjustment?' : 'Decline this adjustment?', message: `${a.merchant}: ${a.old_amount} to ${a.new_amount}.`, action: approve ? 'Authorize' : 'Decline',
    submit: async () => { await this.api.post(`/adjustments/${a.id}/decide`, { approve }); await this.load(); },
  });
}

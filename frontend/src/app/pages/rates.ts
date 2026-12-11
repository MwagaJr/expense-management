import { Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { Api } from '../core/api';
import { Auth } from '../core/auth';
import { Wrapped } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day, today } from '../shared/format';
import { Icon } from '../shared/icon';

interface Rate { id: number; currency: string; rate: string; effective_on: string; author: string | null }

@Component({
  imports: [MatButtonModule, Day, Icon],
  template: `
    <div class="page">
      <div class="page-head"><div><h1>Exchange rates</h1><p class="muted">Each expense uses the rate in force on its own date. Rates are entered here, not fetched.</p></div><button matButton="outlined" (click)="add()"><app-icon name="plus" />Add rate</button></div>
      <section class="panel"><div class="table-wrap"><table class="grid">
        <thead><tr><th>From</th><th>Currency</th><th class="right">Worth in {{ base }}</th><th>Added by</th><th></th></tr></thead>
        <tbody>
          @for (r of rows(); track r.id) { <tr><td>{{ r.effective_on | day }}</td><td>{{ r.currency }}</td><td class="right num">{{ r.rate }}</td><td>{{ r.author ?? '–' }}</td><td class="right"><button matButton (click)="remove(r)" [attr.aria-label]="'Delete ' + r.currency + ' rate'">Delete</button></td></tr> }
          @empty { <tr><td colspan="5" class="empty">No rates yet. Until you add some, expenses can only be in {{ base }}.</td></tr> }
        </tbody>
      </table></div></section>
    </div>`,
})
export class RatesPage {
  private api = inject(Api);
  private auth = inject(Auth);
  private dialogs = inject(Dialogs);
  base = this.auth.meta().base_currency;
  rows = signal<Rate[]>([]);
  constructor() { this.load(); }
  load = () => this.api.get<Wrapped<Rate[]>>('/exchange-rates').then((r) => this.rows.set(r.data), this.dialogs.fail);

  add = () => this.dialogs.form({
    title: 'Add an exchange rate', action: 'Add rate', value: { effective_on: today() },
    fields: [
      { key: 'currency', label: 'Currency', type: 'select', options: this.auth.meta().currencies.filter((c) => c.code !== this.base).map((c) => ({ value: c.code, label: `${c.code} · ${c.name}` })) },
      { key: 'rate', label: `What 1 unit is worth in ${this.base}`, type: 'number' }, { key: 'effective_on', label: 'Applies from', type: 'date' },
    ],
    submit: async (v) => { await this.api.post('/exchange-rates', v); await this.load(); },
  });
  remove = (r: Rate) => this.dialogs.form({ title: `Delete the ${r.currency} rate?`, action: 'Delete', danger: true, submit: async () => { await this.api.delete(`/exchange-rates/${r.id}`); await this.load(); } });
}

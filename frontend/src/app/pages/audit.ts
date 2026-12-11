import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule } from '@angular/material/paginator';
import { Api } from '../core/api';
import { Page } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Day } from '../shared/format';

interface Entry { id: number; user: string | null; action: string; subject_type: string | null; subject_id: number | null; old_values: Record<string, unknown> | null; new_values: Record<string, unknown> | null; ip_address: string | null; created_at: string }

@Component({
  imports: [FormsModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, Day],
  template: `
    <div class="page">
      <div class="page-head"><div><h1>Audit log</h1><p class="muted">Entries cannot be edited or deleted.</p></div></div>
      <div class="filters">
        <mat-form-field appearance="outline" class="wide"><mat-label>Search person or action</mat-label><input matInput [(ngModel)]="f.search" (ngModelChange)="typed()" /></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>From</mat-label><input matInput type="date" [(ngModel)]="f.from" (ngModelChange)="load()" /></mat-form-field>
        <mat-form-field appearance="outline"><mat-label>To</mat-label><input matInput type="date" [(ngModel)]="f.to" (ngModelChange)="load()" /></mat-form-field>
      </div>
      <section class="panel">
        <div class="table-wrap"><table class="grid">
          <thead><tr><th>When</th><th>Who</th><th>What</th><th>Change</th></tr></thead>
          <tbody>
            @for (e of rows(); track e.id) { <tr><td class="nowrap">{{ e.created_at | day: true }}</td><td>{{ e.user ?? 'System' }}<span class="muted small">{{ e.ip_address }}</span></td><td>{{ e.action }}<span class="muted small">{{ e.subject_type }} {{ e.subject_id }}</span></td><td class="change small">{{ change(e) }}</td></tr> }
            @empty { <tr><td colspan="4" class="empty">Nothing found.</td></tr> }
          </tbody>
        </table></div>
        <mat-paginator [length]="total()" [pageIndex]="page - 1" [pageSize]="50" hidePageSize (page)="load($event.pageIndex + 1)" />
      </section>
    </div>`,
  styles: '.change { max-width: 460px; overflow-wrap: anywhere; color: var(--ink-2); }',
})
export class AuditPage {
  private api = inject(Api);
  private dialogs = inject(Dialogs);
  rows = signal<Entry[]>([]);
  total = signal(0);
  f = { search: '', from: '', to: '' };
  page = 1;
  private timer?: ReturnType<typeof setTimeout>;

  constructor() { this.load(); }
  typed() { clearTimeout(this.timer); this.timer = setTimeout(() => this.load(), 300); }
  load(page = 1) {
    this.page = page;
    return this.api.get<Page<Entry>>('/audit-logs', { ...this.f, page }).then((r) => { this.rows.set(r.data); this.total.set(r.total!); }, this.dialogs.fail);
  }

  change(e: Entry): string {
    const show = (v: unknown) => (v === null || v === undefined || v === '' ? 'empty' : typeof v === 'object' ? JSON.stringify(v) : String(v));
    if (e.old_values && e.new_values) return Object.keys(e.new_values).map((k) => `${k}: ${show(e.old_values![k])} → ${show(e.new_values![k])}`).join(', ');
    const all = Object.entries(e.new_values ?? e.old_values ?? {}).filter(([k, v]) => k !== 'id' && v !== null).slice(0, 8);
    return all.map(([k, v]) => `${k}: ${show(v)}`).join(', ').slice(0, 240);
  }
}

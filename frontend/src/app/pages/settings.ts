import { Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { Api } from '../core/api';
import { Auth } from '../core/auth';
import { Named, Wrapped } from '../core/models';
import { Dialogs, Field } from '../shared/dialogs';
import { Money } from '../shared/format';
import { Icon } from '../shared/icon';

interface Category { id: number; name: string; description: string | null; receipt_required_above: string | null; is_active: boolean }
interface Department extends Named { code: string; employees_count: number }
interface Limit { id: number; category_id: number | null; department_id: number | null; category: Named | null; department: Named | null; period: string; amount: string; enforcement: string; is_active: boolean }

@Component({
  imports: [MatButtonModule, Money, Icon],
  template: `
    <div class="page">
      <div class="page-head"><h1>Policy</h1></div>
      <div class="stack">
        <section class="panel">
          <div class="panel-head"><h2>Expense categories</h2><button matButton (click)="category()"><app-icon name="plus" [size]="18" />Add</button></div>
          <div class="table-wrap"><table class="grid"><thead><tr><th>Name</th><th>Receipt needed above</th><th></th><th></th></tr></thead><tbody>
            @for (c of categories(); track c.id) { <tr><td>{{ c.name }}<span class="muted small">{{ c.description }}</span></td><td class="num">{{ c.receipt_required_above === null ? 'Never' : (c.receipt_required_above | money) }}</td><td>@if (!c.is_active) { <span class="tag plain">Retired</span> }</td><td class="right"><button matButton (click)="category(c)" [attr.aria-label]="'Edit ' + c.name">Edit</button></td></tr> }
          </tbody></table></div>
        </section>
        <section class="panel">
          <div class="panel-head"><h2>Spending limits</h2><button matButton (click)="limit()"><app-icon name="plus" [size]="18" />Add</button></div>
          <div class="table-wrap"><table class="grid"><thead><tr><th>Category</th><th>Department</th><th>Limit</th><th>When exceeded</th><th></th></tr></thead><tbody>
            @for (l of limits(); track l.id) { <tr><td>{{ l.category?.name ?? 'All' }}</td><td>{{ l.department?.name ?? 'All' }}</td><td class="num">{{ l.amount | money }} {{ l.period === 'monthly' ? 'per employee each month' : 'per expense' }}</td><td>{{ l.enforcement === 'block' ? 'Cannot be submitted' : 'Approvers are warned' }}@if (!l.is_active) { <span class="muted small">Switched off</span> }</td><td class="right nowrap"><button matButton (click)="limit(l)">Edit</button><button matButton (click)="removeLimit(l)">Delete</button></td></tr> }
            @empty { <tr><td colspan="5" class="empty">No spending limits.</td></tr> }
          </tbody></table></div>
        </section>
        <section class="panel">
          <div class="panel-head"><h2>Departments</h2><button matButton (click)="department()"><app-icon name="plus" [size]="18" />Add</button></div>
          <div class="table-wrap"><table class="grid"><thead><tr><th>Name</th><th>Code</th><th class="right">Employees</th><th></th></tr></thead><tbody>
            @for (d of departments(); track d.id) { <tr><td>{{ d.name }}</td><td>{{ d.code }}</td><td class="right num">{{ d.employees_count }}</td><td class="right"><button matButton (click)="department(d)" [attr.aria-label]="'Edit ' + d.name">Edit</button></td></tr> }
          </tbody></table></div>
        </section>
      </div>
    </div>`,
})
export class SettingsPage {
  private api = inject(Api);
  private auth = inject(Auth);
  private dialogs = inject(Dialogs);
  categories = signal<Category[]>([]);
  departments = signal<Department[]>([]);
  limits = signal<Limit[]>([]);

  constructor() { this.load(); }
  private load = () => this.api.get<Wrapped<{ categories: Category[]; departments: Department[]; limits: Limit[] }>>('/settings').then(({ data }) => {
    this.categories.set(data.categories); this.departments.set(data.departments); this.limits.set(data.limits);
  }, this.dialogs.fail);

  private edit(kind: string, noun: string, fields: Field[], value: Record<string, any>, id?: number) {
    return this.dialogs.form({
      title: `${id ? 'Edit' : 'Add'} ${noun}`, fields, value, action: 'Save',
      submit: async (v) => {
        const body = Object.fromEntries(fields.map((f) => [f.key, v[f.key] ?? null]));
        await (id ? this.api.patch(`/settings/${kind}/${id}`, body) : this.api.post(`/settings/${kind}`, body));
        await Promise.all([this.load(), this.auth.loadMeta()]);
      },
    });
  }

  category = (c?: Category) => this.edit('categories', 'category', [
    { key: 'name', label: 'Name' }, { key: 'description', label: 'Description (optional)', optional: true },
    { key: 'receipt_required_above', label: `Receipt needed above, in ${this.auth.meta().base_currency}`, type: 'number', optional: true, hint: 'Leave empty to never ask for one' }, { key: 'is_active', label: 'Available for new expenses', type: 'checkbox' },
  ], { is_active: true, ...c }, c?.id);

  department = (d?: Department) => this.edit('departments', 'department', [{ key: 'name', label: 'Name' }, { key: 'code', label: 'Code' }], { ...d }, d?.id);

  limit = (l?: Limit) => this.edit('limits', 'spending limit', [
    { key: 'category_id', label: 'Category', type: 'select', optional: true, options: [{ value: null, label: 'All' }, ...this.categories().map((c) => ({ value: c.id, label: c.name }))] },
    { key: 'department_id', label: 'Department', type: 'select', optional: true, options: [{ value: null, label: 'All' }, ...this.departments().map((d) => ({ value: d.id, label: d.name }))] },
    { key: 'period', label: 'Applies', type: 'select', options: [{ value: 'expense', label: 'Per expense' }, { value: 'monthly', label: 'Per employee each month' }] },
    { key: 'amount', label: `Limit in ${this.auth.meta().base_currency}`, type: 'number' },
    { key: 'enforcement', label: 'When exceeded', type: 'select', options: [{ value: 'warn', label: 'Warn the approvers' }, { value: 'block', label: 'Stop the submission' }] }, { key: 'is_active', label: 'Switched on', type: 'checkbox' },
  ], { category_id: null, department_id: null, period: 'expense', enforcement: 'warn', is_active: true, ...l }, l?.id);

  removeLimit = (l: Limit) => this.dialogs.form({ title: 'Delete this spending limit?', action: 'Delete', danger: true, submit: async () => { await this.api.delete(`/settings/limits/${l.id}`); await this.load(); } });
}

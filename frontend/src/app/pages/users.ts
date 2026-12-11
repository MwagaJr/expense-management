import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { Api } from '../core/api';
import { Auth } from '../core/auth';
import { User, Wrapped } from '../core/models';
import { Dialogs } from '../shared/dialogs';
import { Icon } from '../shared/icon';

const ROLES: Record<string, string> = { employee: 'Employee', manager: 'Manager', finance: 'Finance officer', admin: 'Administrator' };

@Component({
  imports: [FormsModule, MatButtonModule, MatFormFieldModule, MatInputModule, Icon],
  template: `
    <div class="page">
      <div class="page-head"><h1>People</h1><button matButton="outlined" (click)="edit()"><app-icon name="plus" />Add person</button></div>
      <div class="filters"><mat-form-field appearance="outline" class="wide"><mat-label>Search name, email or department</mat-label><input matInput [(ngModel)]="search" /></mat-form-field></div>
      <section class="panel"><div class="table-wrap"><table class="grid">
        <thead><tr><th>Name</th><th>Role</th><th>Department</th><th>Manager</th><th></th><th></th></tr></thead>
        <tbody>
          @for (u of rows(); track u.id) { <tr><td>{{ u.name }}<span class="muted small">{{ u.email }} · {{ u.employee_number }}</span></td><td>{{ roles[u.role] }}<span class="muted small">{{ u.job_title }}</span></td><td>{{ u.department?.name }}</td><td>{{ u.manager?.name ?? '–' }}</td><td>@if (!u.is_active) { <span class="tag plain">Deactivated</span> }</td><td class="right"><button matButton (click)="edit(u)" [attr.aria-label]="'Edit ' + u.name">Edit</button></td></tr> }
          @empty { <tr><td colspan="6" class="empty">Nobody found.</td></tr> }
        </tbody>
      </table></div></section>
    </div>`,
})
export class UsersPage {
  private api = inject(Api);
  private auth = inject(Auth);
  private dialogs = inject(Dialogs);
  roles = ROLES;
  search = signal('');
  users = signal<User[]>([]);
  rows = computed(() => { const s = this.search().toLowerCase(); return this.users().filter((u) => `${u.name} ${u.email} ${u.department?.name}`.toLowerCase().includes(s)); });

  constructor() { this.load(); }
  private load = () => this.api.get<Wrapped<User[]>>('/users').then((r) => this.users.set(r.data), this.dialogs.fail);

  edit(u?: User) {
    const managers = this.users().filter((m) => m.role === 'manager' && m.is_active && m.id !== u?.id);
    return this.dialogs.form({
      title: u ? `Edit ${u.name}` : 'Add a person', action: 'Save',
      value: u ? { name: u.name, email: u.email, role: u.role, employee_number: u.employee_number, job_title: u.job_title, department_id: u.department?.id, manager_id: u.manager?.id ?? null, is_active: u.is_active } : { role: 'employee', manager_id: null },
      fields: [
        { key: 'name', label: 'Name' }, { key: 'email', label: 'Email', type: 'email' }, { key: 'password', label: u ? 'New password (optional)' : 'Password', type: 'password', optional: !!u, hint: '10 characters or more' },
        { key: 'role', label: 'Role', type: 'select', options: Object.entries(ROLES).map(([value, label]) => ({ value, label })) }, { key: 'employee_number', label: 'Employee number' }, { key: 'job_title', label: 'Job title (optional)', optional: true },
        { key: 'department_id', label: 'Department', type: 'select', options: this.auth.meta().departments.map((d) => ({ value: d.id, label: d.name })) },
        { key: 'manager_id', label: 'Manager, who approves their reports', type: 'select', optional: true, options: [{ value: null, label: 'None' }, ...managers.map((m) => ({ value: m.employee_id, label: m.name }))] },
        ...(u ? [{ key: 'is_active', label: 'Can sign in', type: 'checkbox' as const }] : []),
      ],
      submit: async (v) => { await (u ? this.api.patch(`/users/${u.id}`, v) : this.api.post('/users', v)); await this.load(); },
    });
  }
}

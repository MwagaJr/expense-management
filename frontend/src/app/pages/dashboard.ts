import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { Api, errorMessage } from '../core/api';
import { Auth } from '../core/auth';
import { Dashboard, Point, Wrapped } from '../core/models';
import { Chart } from '../shared/chart';
import { Money } from '../shared/format';

interface Stat { label: string; key: string; money?: boolean; link?: string; query?: Record<string, string> }
interface Plot { heading: string; key: string; kind: 'columns' | 'bars'; unit?: 'count' }
type Section = 'employee' | 'manager' | 'finance' | 'admin';

const VIEWS: Record<Section, { tab: string; stats: Stat[]; plots: Plot[] }> = {
  employee: {
    tab: 'My expenses',
    stats: [
      { label: 'Total expenses', key: 'total_expenses', money: true, link: '/expenses' }, { label: 'Not on a report yet', key: 'unreported', link: '/expenses', query: { status: 'draft' } },
      { label: 'Pending reports', key: 'pending_reports', link: '/reports' }, { label: 'Needs correction', key: 'needs_correction', link: '/reports', query: { status: 'correction_requested' } },
      { label: 'Approved', key: 'approved', money: true, link: '/reports', query: { status: 'approved' } }, { label: 'Reimbursed', key: 'reimbursed', money: true, link: '/reports', query: { status: 'reimbursed' } },
    ],
    plots: [{ heading: 'My spending by month', key: 'monthly', kind: 'columns' }, { heading: 'My spending by category, last 12 months', key: 'by_category', kind: 'bars' }],
  },
  manager: {
    tab: 'My team',
    stats: [
      { label: 'Awaiting your approval', key: 'awaiting', link: '/approvals' }, { label: 'Approved by you', key: 'approved', link: '/reports/all' },
      { label: 'Rejected', key: 'rejected', link: '/reports/all', query: { status: 'rejected' } }, { label: 'Team spending, 12 months', key: 'team_spend', money: true }, { label: 'Team members', key: 'team_size' },
    ],
    plots: [
      { heading: 'Team spending by month', key: 'monthly', kind: 'columns' }, { heading: 'By employee, last 12 months', key: 'by_employee', kind: 'bars' }, { heading: 'By category, last 12 months', key: 'by_category', kind: 'bars' },
    ],
  },
  finance: {
    tab: 'Finance',
    stats: [
      { label: 'Awaiting your review', key: 'awaiting', link: '/approvals' }, { label: 'Outstanding', key: 'outstanding', money: true, link: '/reimbursements' }, { label: 'Reports to pay', key: 'outstanding_reports', link: '/reimbursements' },
      { label: 'Total approved', key: 'total_approved', money: true }, { label: 'Reimbursed', key: 'reimbursed', money: true }, { label: 'Approved spending this month', key: 'month_spend', money: true },
    ],
    plots: [
      { heading: 'Approved spending by month', key: 'monthly', kind: 'columns' }, { heading: 'By department, last 12 months', key: 'by_department', kind: 'bars' }, { heading: 'By category, last 12 months', key: 'by_category', kind: 'bars' },
    ],
  },
  admin: {
    tab: 'Organization',
    stats: [
      { label: 'Active employees', key: 'employees', link: '/users' }, { label: 'Departments', key: 'departments', link: '/settings' }, { label: 'Expense categories', key: 'categories', link: '/settings' },
      { label: 'Expenses recorded', key: 'expenses' }, { label: 'Total recorded', key: 'total_expenses', money: true }, { label: 'Adjustments to authorize', key: 'pending_adjustments', link: '/adjustments' },
    ],
    plots: [
      { heading: 'Approved spending by month', key: 'monthly', kind: 'columns' }, { heading: 'By department, last 12 months', key: 'by_department', kind: 'bars' },
      { heading: 'By category, last 12 months', key: 'by_category', kind: 'bars' }, { heading: 'Reports by status', key: 'by_status', kind: 'bars', unit: 'count' },
    ],
  },
};

@Component({
  imports: [RouterLink, MatButtonToggleModule, Chart, Money],
  template: `
    <div class="page">
      <div class="page-head">
        <h1>Dashboard</h1>
        @if (tabs().length > 1) {
          <mat-button-toggle-group [value]="section()" (change)="chosen.set($event.value)" hideSingleSelectionIndicator aria-label="View">
            @for (t of tabs(); track t) { <mat-button-toggle [value]="t">{{ views[t].tab }}</mat-button-toggle> }
          </mat-button-toggle-group>
        }
      </div>
      @if (error()) { <div class="notice bad">{{ error() }}</div> }
      @if (figures(); as f) {
        <div class="stack">
          <div class="stats">
            @for (s of view().stats; track s.key) {
              @if (s.link) { <a [routerLink]="s.link" [queryParams]="s.query"><span>{{ s.label }}</span><strong>{{ s.money ? (f[s.key] | money) : f[s.key] }}</strong></a> }
              @else { <div><span>{{ s.label }}</span><strong>{{ s.money ? (f[s.key] | money) : f[s.key] }}</strong></div> }
            }
          </div>
          <div class="charts">
            @for (p of view().plots; track section() + p.key) { <app-chart [class.wide]="p.kind === 'columns' && view().plots.length > 2" [heading]="p.heading" [data]="points(p.key)" [kind]="p.kind" [unit]="p.unit ?? 'money'" /> }
          </div>
        </div>
      }
    </div>`,
  styles: '.charts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; } .wide { grid-column: 1 / -1; } @media (max-width: 900px) { .charts { grid-template-columns: minmax(0, 1fr); } }',
})
export class DashboardPage {
  private api = inject(Api);
  private auth = inject(Auth);
  views = VIEWS;
  data = signal<Dashboard | null>(null);
  chosen = signal<Section | null>(null);
  error = signal('');
  tabs = computed(() => (['admin', 'finance', 'manager', 'employee'] as Section[]).filter((s) => this.data()?.[s]));
  section = computed(() => this.chosen() ?? this.tabs()[0] ?? 'employee');
  view = computed(() => VIEWS[this.section()]);
  figures = computed(() => this.data()?.[this.section()] as Record<string, any> | null | undefined);
  points = (key: string) => (this.figures()?.[key] ?? []) as Point[];

  constructor() {
    this.api.get<Wrapped<Dashboard>>('/dashboard').then((r) => this.data.set(r.data), (e) => this.error.set(errorMessage(e)));
  }
}

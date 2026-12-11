import { Routes } from '@angular/router';
import { requires, signedIn } from './core/auth';
import { Shell } from './layout/shell';

export const routes: Routes = [
  { path: 'login', loadComponent: () => import('./pages/login').then((m) => m.LoginPage) },
  {
    path: '', component: Shell, canActivate: [signedIn],
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./pages/dashboard').then((m) => m.DashboardPage) },
      { path: 'expenses', loadComponent: () => import('./pages/expenses').then((m) => m.ExpensesPage) },
      { path: 'expenses/:id', loadComponent: () => import('./pages/expense-form').then((m) => m.ExpenseFormPage) },
      { path: 'reports', data: { scope: 'mine' }, loadComponent: () => import('./pages/reports').then((m) => m.ReportsPage) },
      { path: 'reports/all', data: { scope: 'all' }, loadComponent: () => import('./pages/reports').then((m) => m.ReportsPage) },
      { path: 'approvals', data: { scope: 'awaiting' }, loadComponent: () => import('./pages/reports').then((m) => m.ReportsPage) },
      { path: 'reports/:id/edit', loadComponent: () => import('./pages/report-form').then((m) => m.ReportFormPage) },
      { path: 'reports/:id', loadComponent: () => import('./pages/report').then((m) => m.ReportPage) },
      { path: 'reimbursements', canActivate: [requires('reimbursements.manage')], loadComponent: () => import('./pages/reimbursements').then((m) => m.ReimbursementsPage) },
      { path: 'adjustments', canActivate: [requires('adjustments.request', 'adjustments.authorize')], loadComponent: () => import('./pages/adjustments').then((m) => m.AdjustmentsPage) },
      { path: 'financial-reports', canActivate: [requires('financial-reports.view')], loadComponent: () => import('./pages/financial-reports').then((m) => m.FinancialReportsPage) },
      { path: 'rates', canActivate: [requires('rates.manage')], loadComponent: () => import('./pages/rates').then((m) => m.RatesPage) },
      { path: 'settings', canActivate: [requires('settings.manage')], loadComponent: () => import('./pages/settings').then((m) => m.SettingsPage) },
      { path: 'users', canActivate: [requires('users.manage')], loadComponent: () => import('./pages/users').then((m) => m.UsersPage) },
      { path: 'audit', canActivate: [requires('audit.view')], loadComponent: () => import('./pages/audit').then((m) => m.AuditPage) },
    ],
  },
  { path: '**', redirectTo: '' },
];

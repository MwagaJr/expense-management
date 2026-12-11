import { Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatMenuModule } from '@angular/material/menu';
import { Api } from '../core/api';
import { Auth } from '../core/auth';
import { Notice, Wrapped } from '../core/models';
import { Day } from '../shared/format';
import { Icon, IconName } from '../shared/icon';

interface Link { path: string; label: string; icon: IconName; needs?: string[]; exact?: boolean }

const LINKS: { title?: string; links: Link[] }[] = [
  { links: [
    { path: '/', label: 'Dashboard', icon: 'dashboard', exact: true },
    { path: '/expenses', label: 'Expenses', icon: 'receipt' },
    { path: '/reports', label: 'My reports', icon: 'folder', exact: true },
  ] },
  { title: 'Review', links: [
    { path: '/approvals', label: 'Approvals', icon: 'approvals', needs: ['reports.approve', 'reports.finance-review'] },
    { path: '/reports/all', label: 'All reports', icon: 'folders', needs: ['reports.approve', 'reports.view-all'] },
    { path: '/reimbursements', label: 'Reimbursements', icon: 'cash', needs: ['reimbursements.manage'] },
    { path: '/adjustments', label: 'Adjustments', icon: 'adjust', needs: ['adjustments.request', 'adjustments.authorize'] },
    { path: '/financial-reports', label: 'Financial reports', icon: 'financial', needs: ['financial-reports.view'] },
  ] },
  { title: 'Manage', links: [
    { path: '/rates', label: 'Exchange rates', icon: 'rates', needs: ['rates.manage'] },
    { path: '/users', label: 'People', icon: 'users', needs: ['users.manage'] },
    { path: '/settings', label: 'Policy', icon: 'settings', needs: ['settings.manage'] },
    { path: '/audit', label: 'Audit log', icon: 'history', needs: ['audit.view'] },
  ] },
];

@Component({
  imports: [RouterOutlet, RouterLink, RouterLinkActive, MatButtonModule, MatMenuModule, Icon, Day],
  template: `
    @if (open()) { <div class="scrim" (click)="open.set(false)"></div> }
    <aside [class.open]="open()">
      <a class="brand" routerLink="/"><img src="favicon.svg" alt="" width="28" height="28" />Reimburse</a>
      <nav aria-label="Main">
        @for (group of groups(); track $index) {
          @if (group.title) { <p>{{ group.title }}</p> }
          @for (l of group.links; track l.path) {
            <a [routerLink]="l.path" routerLinkActive="on" [routerLinkActiveOptions]="{ exact: !!l.exact }"><app-icon [name]="l.icon" />{{ l.label }}</a>
          }
        }
      </nav>
    </aside>
    <div class="body">
      <header>
        <button matIconButton class="burger" aria-label="Menu" (click)="open.set(true)"><app-icon name="menu" /></button>
        <a matButton="filled" routerLink="/expenses/new"><app-icon name="plus" />New expense</a>
        <span class="gap"></span>
        <button matIconButton class="bell" [attr.aria-label]="'Notifications, ' + unread() + ' unread'" [matMenuTriggerFor]="notices" (menuOpened)="seen()">
          <app-icon name="bell" />@if (unread()) { <i>{{ unread() > 9 ? '9+' : unread() }}</i> }
        </button>
        <mat-menu #notices="matMenu" class="notices">
          @for (n of items(); track n.id) {
            <button mat-menu-item [routerLink]="['/reports', n.report_id]"><strong>{{ n.title }}</strong><span class="muted small">{{ n.body }}</span><span class="muted small">{{ n.created_at | day: true }}</span></button>
          } @empty { <p class="empty">No notifications yet.</p> }
        </mat-menu>
        <button matButton [matMenuTriggerFor]="me"><span class="who"><strong>{{ auth.user()?.name }}</strong><span class="muted">{{ roles[auth.user()?.role ?? ''] }}</span></span></button>
        <mat-menu #me="matMenu"><button mat-menu-item (click)="logout()">Sign out</button></mat-menu>
      </header>
      <main><router-outlet /></main>
    </div>`,
  styles: `
    :host { display: grid; grid-template-columns: 228px minmax(0, 1fr); min-height: 100vh; }
    aside { position: sticky; top: 0; height: 100vh; overflow-y: auto; padding: 16px 12px; background: var(--side); }
    .brand { display: flex; align-items: center; gap: 10px; padding: 0 10px 18px; font-size: 18px; font-weight: 650; color: #fff; }
    .brand:hover { text-decoration: none; }
    nav { display: grid; gap: 2px; } nav p { margin: 16px 11px 4px; font-size: 12.5px; color: #8fb0a7; }
    nav a { display: flex; align-items: center; gap: 11px; padding: 8px 11px; border-radius: 6px; color: var(--side-ink); font-weight: 500; text-decoration: none; }
    nav a:hover { background: rgba(255,255,255,.07); color: #fff; } nav a.on { background: rgba(255,255,255,.13); color: #fff; }
    aside :focus-visible { outline-color: #fff; }
    header { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 8px; height: 60px; padding: 0 32px; background: var(--surface); border-bottom: 1px solid var(--line); }
    .gap { flex: 1; } .burger { display: none; }
    .bell { position: relative; } .bell i { position: absolute; top: 2px; right: 2px; min-width: 17px; padding: 0 4px; border-radius: 9px; background: var(--bad); color: #fff; font: 600 11px/17px 'Inter Variable', sans-serif; text-align: center; }
    .who { display: block; text-align: left; line-height: 1.3; font-size: 13px; color: var(--ink); } .who span, .who strong { display: block; font-weight: 400; } .who strong { font-weight: 600; }
    .scrim { display: none; }
    @media (max-width: 900px) {
      :host { display: block; }
      aside { position: fixed; inset: 0 auto 0 0; z-index: 20; width: 250px; transform: translateX(-100%); visibility: hidden; transition: transform .2s, visibility .2s; } aside.open { transform: none; visibility: visible; }
      .scrim { display: block; position: fixed; inset: 0; z-index: 15; background: rgba(10,25,22,.45); }
      .burger { display: inline-flex; } header { padding: 0 10px; }
      .who span { display: none; } .who strong { max-width: 92px; overflow: hidden; text-overflow: ellipsis; }
    }`,
})
export class Shell {
  auth = inject(Auth);
  private router = inject(Router);
  private api = inject(Api);
  open = signal(false);
  unread = signal(0);
  items = signal<Notice[]>([]);
  roles: Record<string, string> = { employee: 'Employee', manager: 'Manager', finance: 'Finance officer', admin: 'Administrator' };
  groups = computed(() => LINKS.map((g) => ({ ...g, links: g.links.filter((l) => !l.needs || this.auth.can(...l.needs)) })).filter((g) => g.links.length));

  constructor() {
    this.load();
    const timer = setInterval(() => document.visibilityState === 'visible' && this.load(), 45_000);
    const nav = this.router.events.subscribe((e) => e instanceof NavigationEnd && this.open.set(false));
    inject(DestroyRef).onDestroy(() => { clearInterval(timer); nav.unsubscribe(); });
  }

  private async load() {
    try {
      const { data } = await this.api.get<Wrapped<{ unread: number; items: Notice[] }>>('/notifications');
      this.unread.set(data.unread);
      this.items.set(data.items);
    } catch { /* The next poll tries again. */ }
  }

  seen() {
    if (!this.unread()) return;
    this.unread.set(0);
    this.api.post('/notifications/read').catch(() => undefined);
  }

  async logout() {
    await this.auth.logout();
    this.router.navigateByUrl('/login');
  }
}

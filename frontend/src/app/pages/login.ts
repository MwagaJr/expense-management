import { Component, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { errorMessage } from '../core/api';
import { Auth } from '../core/auth';
import { Icon } from '../shared/icon';

@Component({
  imports: [FormsModule, MatButtonModule, MatFormFieldModule, MatInputModule, Icon],
  template: `
    <form class="panel" (ngSubmit)="submit()">
      <div class="brand"><img src="favicon.svg" alt="" width="36" height="36" /><h1>Sign in to Reimburse</h1></div>
      @if (error()) { <div class="notice bad" role="alert"><app-icon name="error" [size]="18" />{{ error() }}</div> }
      <mat-form-field appearance="outline"><mat-label>Email</mat-label><input matInput type="email" name="email" autocomplete="username" required [(ngModel)]="email" /></mat-form-field>
      <mat-form-field appearance="outline"><mat-label>Password</mat-label><input matInput type="password" name="password" autocomplete="current-password" required [(ngModel)]="password" /></mat-form-field>
      <button matButton="filled" type="submit" [disabled]="busy() || !email || !password">{{ busy() ? 'Signing in…' : 'Sign in' }}</button>
    </form>`,
  styles: `
    :host { display: grid; place-items: center; min-height: 100vh; padding: 20px; background: var(--side); }
    form { width: 100%; max-width: 380px; padding: 32px; display: grid; gap: 14px; border: 0; }
    .brand { display: grid; gap: 14px; margin-bottom: 8px; } button { height: 42px; }
  `,
})
export class LoginPage {
  private auth = inject(Auth);
  private router = inject(Router);
  returnTo = input<string>();
  email = '';
  password = '';
  busy = signal(false);
  error = signal('');

  async submit() {
    this.busy.set(true);
    this.error.set('');
    try {
      await this.auth.login(this.email, this.password);
      const target = this.returnTo();
      // Only ever go to a path inside this app.
      await this.router.navigateByUrl(target && /^\/(?![\/\\])/.test(target) ? target : '/');
    } catch (e) {
      this.error.set(errorMessage(e));
    } finally {
      this.busy.set(false);
    }
  }
}

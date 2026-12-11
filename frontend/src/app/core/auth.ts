import { HttpClient, HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, firstValueFrom, throwError } from 'rxjs';
import { Meta, User, Wrapped } from './models';

/** The session lives in an HttpOnly cookie; nothing secret is kept in JavaScript. */
@Injectable({ providedIn: 'root' })
export class Auth {
  private http = inject(HttpClient);
  readonly user = signal<User | null>(null);
  /** Currencies, categories and the like. Always loaded while somebody is signed in. */
  readonly meta = signal<Meta>(undefined as unknown as Meta);

  can = (...permissions: string[]) => permissions.some((p) => this.user()?.permissions.includes(p));

  async restore() {
    try {
      const user = (await firstValueFrom(this.http.get<Wrapped<User>>('/api/v1/me'))).data;
      await this.loadMeta();
      this.user.set(user);
    } catch {
      this.user.set(null);
    }
  }

  async login(email: string, password: string) {
    await firstValueFrom(this.http.get('/sanctum/csrf-cookie'));
    const user = (await firstValueFrom(this.http.post<Wrapped<User>>('/api/v1/login', { email, password }))).data;
    await this.loadMeta();
    this.user.set(user);
  }

  async logout() {
    await firstValueFrom(this.http.post('/api/v1/logout', {})).catch(() => undefined);
    this.user.set(null);
  }

  async loadMeta() {
    this.meta.set((await firstValueFrom(this.http.get<Wrapped<Meta>>('/api/v1/meta'))).data);
  }
}

/** Sends people back to the sign-in page when their session ends. */
export const sessionInterceptor: HttpInterceptorFn = (request, next) => {
  const auth = inject(Auth);
  const router = inject(Router);
  return next(request).pipe(
    catchError((error: HttpErrorResponse) => {
      if ((error.status === 401 || error.status === 419) && auth.user()) {
        auth.user.set(null);
        router.navigate(['/login'], { queryParams: { returnTo: router.url } });
      }
      return throwError(() => error);
    }),
  );
};

export const signedIn: CanActivateFn = (_, state) =>
  inject(Auth).user() ? true : inject(Router).createUrlTree(['/login'], { queryParams: state.url === '/' ? {} : { returnTo: state.url } });

/** Hides pages a user cannot use. The API enforces the same rules independently. */
export const requires = (...permissions: string[]): CanActivateFn => () => inject(Auth).can(...permissions) || inject(Router).createUrlTree(['/']);

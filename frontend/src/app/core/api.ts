import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';

export type Query = Record<string, string | number | null | undefined>;
export const BASE = '/api/v1';

/** Thin promise wrapper over the REST API. */
@Injectable({ providedIn: 'root' })
export class Api {
  private http = inject(HttpClient);

  get = <T>(path: string, query: Query = {}) => firstValueFrom(this.http.get<T>(BASE + path, { params: clean(query) }));
  post = <T>(path: string, body: object = {}) => firstValueFrom(this.http.post<T>(BASE + path, body));
  put = <T>(path: string, body: object) => firstValueFrom(this.http.put<T>(BASE + path, body));
  patch = <T>(path: string, body: object) => firstValueFrom(this.http.patch<T>(BASE + path, body));
  delete = (path: string) => firstValueFrom(this.http.delete<void>(BASE + path));
  url = (path: string, query: Query = {}) => `${BASE}${path}?${new URLSearchParams(clean(query))}`;
}

const clean = (query: Query) =>
  Object.fromEntries(Object.entries(query).filter(([, v]) => v !== '' && v != null).map(([k, v]) => [k, String(v)]));

/** A message worth showing to a person. */
export function errorMessage(error: unknown): string {
  if (!(error instanceof HttpErrorResponse)) return 'Something went wrong.';
  if (error.status === 0) return 'The server could not be reached. Check your connection.';
  if (error.status === 413) return 'The file is too large.';
  if (error.status === 429) return 'Too many requests. Wait a minute and try again.';
  const first = Object.values((error.error?.errors ?? {}) as Record<string, string[]>)[0]?.[0];
  if (first) return first;
  return error.status >= 500 ? 'The server had a problem. Try again.' : (error.error?.message ?? 'Something went wrong.');
}

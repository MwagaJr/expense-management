import { Component, Pipe, PipeTransform, computed, inject, input } from '@angular/core';
import { Auth } from '../core/auth';
import { STATUS, Status } from '../core/models';

/** Formats an amount. Without a currency it is in the base currency. */
@Pipe({ name: 'money' })
export class Money implements PipeTransform {
  private auth = inject(Auth);
  transform(value: unknown, currency?: string): string {
    if (value === null || value === undefined || value === '') return '–';
    return new Intl.NumberFormat('en-US', { style: 'currency', currency: currency ?? this.auth.meta().base_currency, minimumFractionDigits: 2 }).format(Number(value));
  }
}

/** Plain dates stay on their own day; timestamps are shown in the reader's time zone. */
@Pipe({ name: 'day' })
export class Day implements PipeTransform {
  transform(value: string | null | undefined, time = false): string {
    if (!value) return '–';
    const plain = value.length === 10;
    return new Intl.DateTimeFormat('en-GB', {
      day: 'numeric', month: 'short', year: 'numeric', ...(plain ? { timeZone: 'UTC' } : {}), ...(time ? { hour: '2-digit', minute: '2-digit' } : {}),
    }).format(new Date(value));
  }
}

@Component({
  selector: 'app-status',
  template: `<span [class]="'tag ' + view().tone">{{ view().label }}</span>`,
})
export class StatusTag {
  status = input.required<Status>();
  view = computed(() => STATUS[this.status()]);
}

export const today = () => {
  const d = new Date();
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
};
export const monthStart = () => today().slice(0, 8) + '01';

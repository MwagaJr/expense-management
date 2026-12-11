import { Component, DestroyRef, ElementRef, computed, effect, inject, input, signal, viewChild } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import type { EChartsType } from 'echarts/core';
import { Auth } from '../core/auth';
import { Point, STATUS, Status } from '../core/models';

const INK = '#16202e', INK_2 = '#55606f', LINE = '#e4e8ec', SERIES = '#0b7d66';

/** One measure as columns (over time) or bars (by name). Every chart can also be read as a table. */
@Component({
  selector: 'app-chart',
  imports: [MatButtonModule],
  template: `
    <div class="panel-head">
      <h2>{{ heading() }}</h2>
      @if (!empty()) { <button matButton (click)="table.set(!table())">{{ table() ? 'Chart' : 'Table' }}</button> }
    </div>
    @if (empty()) {
      <p class="empty">Nothing to show yet.</p>
    } @else if (table()) {
      <div class="table-wrap"><table class="grid"><tbody>
        @for (p of points(); track p.label) { <tr><td>{{ p.label }}</td><td class="right num">{{ full(p.value) }}</td></tr> }
      </tbody></table></div>
    } @else {
      <div #host class="host" role="img" [attr.aria-label]="heading() + '. Use the Table button for the figures.'" [style.height.px]="height()"></div>
    }`,
  styles: ':host { display: block; background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); min-width: 0 } .host { margin: 8px 12px 12px } .panel-head { padding-block: 6px; min-height: 48px }',
})
export class Chart {
  heading = input.required<string>();
  data = input.required<Point[]>();
  kind = input<'columns' | 'bars'>('bars');
  unit = input<'money' | 'count'>('money');
  table = signal(false);
  private host = viewChild<ElementRef<HTMLElement>>('host');
  private currency = inject(Auth).meta().base_currency;

  points = computed(() => this.data().map((p) => ({ label: this.name(p.label), value: Number(p.value) })));
  empty = computed(() => this.points().every((p) => p.value === 0));
  height = computed(() => (this.kind() === 'columns' ? 260 : 24 + this.points().length * 34));

  full = (v: number) => (this.unit() === 'count' ? String(v) : new Intl.NumberFormat('en-US', { style: 'currency', currency: this.currency }).format(v));
  private short = (v: number) => (this.unit() === 'count' ? String(v) : new Intl.NumberFormat('en-US', { style: 'currency', currency: this.currency, notation: v >= 10000 ? 'compact' : 'standard', maximumFractionDigits: v >= 10000 ? 1 : 0 }).format(v));
  private name = (label: string) => {
    if (/^\d{4}-\d{2}$/.test(label)) return new Date(`${label}-01T00:00Z`).toLocaleDateString('en-GB', { month: 'short', year: '2-digit', timeZone: 'UTC' });
    return STATUS[label as Status]?.label ?? label;
  };

  constructor() {
    let chart: EChartsType | undefined;
    let observer: ResizeObserver | undefined;
    const drop = () => { observer?.disconnect(); chart?.dispose(); chart = undefined; };
    inject(DestroyRef).onDestroy(drop);

    effect(async () => {
      const element = this.host()?.nativeElement;
      const option = this.option();
      if (!element) return drop();
      const echarts = await import('./echarts').then((m) => m.echarts);
      if (!element.isConnected) return;
      if (!chart || chart.getDom() !== element) {
        drop();
        chart = echarts.init(element);
        observer = new ResizeObserver(() => chart?.resize());
        observer.observe(element);
      }
      chart.setOption(option, true);
    });
  }

  private option() {
    const columns = this.kind() === 'columns';
    const points = columns ? this.points() : [...this.points()].reverse();
    const labels = { type: 'category', data: points.map((p) => p.label), axisTick: { show: false }, axisLine: { show: columns, lineStyle: { color: LINE } }, axisLabel: { color: INK_2, width: 120, overflow: 'truncate' } };
    const values = { type: 'value', show: columns, splitNumber: 4, axisLabel: { color: INK_2, formatter: (v: number) => this.short(v) }, splitLine: { lineStyle: { color: LINE } } };
    return {
      animationDuration: 300,
      textStyle: { fontFamily: 'Inter Variable, sans-serif' },
      grid: columns ? { left: 4, right: 8, top: 14, bottom: 4, containLabel: true } : { left: 4, right: 70, top: 0, bottom: 0, containLabel: true },
      tooltip: {
        trigger: 'axis', axisPointer: { type: 'shadow', shadowStyle: { color: 'rgba(22,32,46,.05)' } }, confine: true, textStyle: { color: INK, fontSize: 13 },
        valueFormatter: (v: unknown) => this.full(Number(v)),
      },
      xAxis: columns ? labels : values,
      yAxis: columns ? values : labels,
      series: [{
        type: 'bar', name: this.heading(), data: points.map((p) => p.value), barMaxWidth: columns ? 24 : 16, itemStyle: { color: SERIES, borderRadius: columns ? [4, 4, 0, 0] : [0, 4, 4, 0] },
        label: { show: !columns, position: 'right', color: INK, formatter: (p: { value: number }) => this.short(p.value) },
      }],
    } as Parameters<EChartsType['setOption']>[0];
  }
}

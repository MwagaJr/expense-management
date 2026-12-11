import { Component, Injectable, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MAT_DIALOG_DATA, MatDialog, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar } from '@angular/material/snack-bar';
import { firstValueFrom } from 'rxjs';
import { errorMessage } from '../core/api';
import { Icon } from './icon';

export interface Field {
  key: string; label: string; type?: 'text' | 'number' | 'date' | 'email' | 'password' | 'textarea' | 'select' | 'checkbox';
  options?: { value: unknown; label: string }[]; optional?: boolean; hint?: string; max?: string;
}
export interface FormSpec {
  title: string; message?: string; list?: string[]; fields?: Field[]; value?: Record<string, unknown>; action: string; danger?: boolean;
  /** Runs on confirm. The dialog stays open and shows the message if this fails. */
  submit: (value: Record<string, any>) => Promise<unknown>;
}

/** Confirmations and short forms. Closes with the result of `submit`, or undefined when cancelled. */
@Component({
  imports: [FormsModule, MatButtonModule, MatCheckboxModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, Icon],
  template: `
    <h2 mat-dialog-title>{{ spec.title }}</h2>
    <form #form="ngForm" (ngSubmit)="submit()">
      <mat-dialog-content>
        @if (spec.message) { <p>{{ spec.message }}</p> }
        @if (spec.list) { <ul>@for (line of spec.list; track $index) { <li>{{ line }}</li> }</ul> }
        @if (error()) { <div class="notice bad" role="alert"><app-icon name="error" [size]="18" />{{ error() }}</div> }
        @for (f of spec.fields; track f.key) {
          @if (f.type === 'checkbox') {
            <mat-checkbox [name]="f.key" [(ngModel)]="value[f.key]">{{ f.label }}</mat-checkbox>
          } @else {
            <mat-form-field appearance="outline">
              <mat-label>{{ f.label }}</mat-label>
              @switch (f.type) {
                @case ('select') {
                  <mat-select [name]="f.key" [required]="!f.optional" [(ngModel)]="value[f.key]">@for (o of f.options; track o.value) { <mat-option [value]="o.value">{{ o.label }}</mat-option> }</mat-select>
                }
                @case ('textarea') { <textarea matInput rows="3" maxlength="1000" [name]="f.key" [required]="!f.optional" [(ngModel)]="value[f.key]"></textarea> }
                @default { <input matInput [type]="f.type === 'number' ? 'text' : (f.type ?? 'text')" [attr.inputmode]="f.type === 'number' ? 'decimal' : null" [attr.max]="f.max" [name]="f.key" [required]="!f.optional" autocomplete="off" [(ngModel)]="value[f.key]" /> }
              }
              @if (f.hint) { <mat-hint>{{ f.hint }}</mat-hint> }
            </mat-form-field>
          }
        }
      </mat-dialog-content>
      <mat-dialog-actions align="end">
        <button matButton type="button" mat-dialog-close>Cancel</button>
        <button matButton="filled" type="submit" [class.danger]="spec.danger" [disabled]="busy() || form.invalid">{{ spec.action }}</button>
      </mat-dialog-actions>
    </form>`,
  styles: 'mat-dialog-content { display: grid; gap: 10px; color: var(--ink); } mat-dialog-content > :first-child { margin-top: 4px } ul { margin: 0; padding-left: 18px; display: grid; gap: 4px; }',
})
export class FormDialog {
  spec = inject<FormSpec>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<FormDialog>);
  value: Record<string, any> = { ...this.spec.value };
  busy = signal(false);
  error = signal('');

  async submit() {
    this.busy.set(true);
    this.error.set('');
    try {
      const clean = Object.fromEntries(Object.entries(this.value).map(([k, v]) => [k, v === '' ? null : v]));
      this.ref.close((await this.spec.submit(clean)) ?? true);
    } catch (e) {
      this.error.set(errorMessage(e));
      this.busy.set(false);
    }
  }
}

@Injectable({ providedIn: 'root' })
export class Dialogs {
  private dialog = inject(MatDialog);
  private snack = inject(MatSnackBar);

  form = <T = unknown>(spec: FormSpec): Promise<T | undefined> => firstValueFrom(this.dialog.open(FormDialog, { data: spec, width: '480px' }).afterClosed());
  say = (message: string) => this.snack.open(message, undefined, { duration: 4000 });
  fail = (e: unknown) => this.snack.open(errorMessage(e), 'Dismiss', { duration: 10000 });
}

import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { Observable } from 'rxjs';
import { errorMessage } from '../core/notify.service';
import { parseDecimal } from '../core/format';

export interface FormField {
  key: string;
  label: string;
  type: 'text' | 'number' | 'select' | 'bool' | 'json' | 'date' | 'textarea';
  options?: { value: unknown; label: string }[];
  required?: boolean;
  hint?: string;
  hidden?: boolean;
}

export interface FormDialogData {
  title: string;
  fields: FormField[];
  value: Record<string, unknown>;
  save: (value: Record<string, unknown>) => Observable<unknown>;
}

/** Formulario genérico en diálogo: arma los campos según su definición y llama a save(). */
@Component({
  selector: 'app-form-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule],
  template: `
    <h2 mat-dialog-title>{{ data.title }}</h2>
    <mat-dialog-content>
      <div class="fields">
        @for (f of visibleFields; track f.key) {
          @switch (f.type) {
            @case ('bool') {
              <mat-slide-toggle [(ngModel)]="model[f.key]">{{ f.label }}</mat-slide-toggle>
            }
            @case ('select') {
              <mat-form-field><mat-label>{{ f.label }}</mat-label>
                <mat-select [(ngModel)]="model[f.key]">
                  @for (o of f.options; track $index) { <mat-option [value]="o.value">{{ o.label }}</mat-option> }
                </mat-select>
                @if (f.hint) { <mat-hint>{{ f.hint }}</mat-hint> }
              </mat-form-field>
            }
            @case ('textarea') {
              <mat-form-field class="wide"><mat-label>{{ f.label }}</mat-label><textarea matInput rows="3" [(ngModel)]="model[f.key]"></textarea></mat-form-field>
            }
            @case ('json') {
              <mat-form-field class="wide"><mat-label>{{ f.label }}</mat-label><textarea matInput rows="3" [(ngModel)]="jsonText[f.key]" class="mono"></textarea>
                @if (f.hint) { <mat-hint>{{ f.hint }}</mat-hint> }</mat-form-field>
            }
            @case ('date') {
              <mat-form-field><mat-label>{{ f.label }}</mat-label><input matInput type="date" [(ngModel)]="model[f.key]" /></mat-form-field>
            }
            @default {
              <mat-form-field><mat-label>{{ f.label }}</mat-label>
                <input matInput [(ngModel)]="model[f.key]" [attr.inputmode]="f.type === 'number' ? 'decimal' : null" />
                @if (f.hint) { <mat-hint>{{ f.hint }}</mat-hint> }
              </mat-form-field>
            }
          }
        }
      </div>
      @if (error()) { <p class="err">{{ error() }}</p> }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" [disabled]="saving()" (click)="submit()">Guardar</button>
    </mat-dialog-actions>
  `,
  styles: [`.fields { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 12px; padding-top: 6px; align-items: center; }
    .wide { grid-column: 1 / -1; } .err { color: #c62828; } .mono { font-family: monospace; }
    @media (max-width: 600px) { .fields { grid-template-columns: 1fr; } }`],
})
export class FormDialogComponent {
  data = inject<FormDialogData>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<FormDialogComponent>);
  model: Record<string, unknown> = { ...this.data.value };
  jsonText: Record<string, string> = {};
  visibleFields = this.data.fields.filter((f) => !f.hidden);
  saving = signal(false);
  error = signal('');

  constructor() {
    for (const f of this.data.fields) {
      if (f.type === 'json') this.jsonText[f.key] = JSON.stringify(this.model[f.key] ?? {}, null, 0);
      if (f.type === 'number' && this.model[f.key] !== null && this.model[f.key] !== undefined) {
        this.model[f.key] = String(this.model[f.key]).replace('.', ',');
      }
    }
  }

  submit(): void {
    const out: Record<string, unknown> = { ...this.model };
    for (const f of this.data.fields) {
      if (f.type === 'json') {
        try { out[f.key] = this.jsonText[f.key]?.trim() ? JSON.parse(this.jsonText[f.key]) : {}; } catch {
          this.error.set(`${f.label}: JSON inválido.`); return;
        }
      }
      if (f.type === 'number') {
        const raw = out[f.key];
        out[f.key] = raw === '' || raw === null || raw === undefined ? null : parseDecimal(String(raw));
        if (f.required && out[f.key] === null) { this.error.set(`${f.label}: número inválido.`); return; }
      }
      if (f.required && (out[f.key] === null || out[f.key] === undefined || out[f.key] === '')) {
        this.error.set(`Completá ${f.label.toLowerCase()}.`); return;
      }
    }
    this.saving.set(true);
    this.error.set('');
    this.data.save(out).subscribe({
      next: (r) => this.ref.close(r ?? true),
      error: (e) => { this.error.set(errorMessage(e)); this.saving.set(false); },
    });
  }
}

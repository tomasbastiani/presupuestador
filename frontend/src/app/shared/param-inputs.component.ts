import { Component, OnChanges, input, output } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { ParamDef } from '../core/models';
import { formatNum, parseDecimal } from '../core/format';

export type ParamValues = Record<string, string | number | boolean | null>;

/**
 * Inputs para los parámetros de una partida. Acepta decimales con coma o punto
 * y emite los valores normalizados (números con punto).
 */
@Component({
  selector: 'app-param-inputs',
  standalone: true,
  imports: [FormsModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule],
  template: `
    <div class="params">
      @for (p of defs(); track p.name) {
        @if (p.derived) {
          <mat-form-field class="param">
            <mat-label>{{ p.label }} (calculado)</mat-label>
            <input matInput [value]="display(computedValues()?.[p.name])" disabled />
            @if (p.unit) { <span matTextSuffix>{{ p.unit }}</span> }
          </mat-form-field>
        } @else {
          @switch (p.type) {
            @case ('boolean') {
              <mat-slide-toggle class="param toggle" [disabled]="disabled()" [ngModel]="!!text[p.name]"
                (ngModelChange)="text[p.name] = $event; emit()">{{ p.label }}</mat-slide-toggle>
            }
            @case ('select') {
              <mat-form-field class="param">
                <mat-label>{{ p.label }}</mat-label>
                <mat-select [disabled]="disabled()" [ngModel]="text[p.name]" (ngModelChange)="text[p.name] = $event; emit()">
                  @for (o of p.options ?? []; track o.value) { <mat-option [value]="'' + o.value">{{ o.label }}</mat-option> }
                </mat-select>
              </mat-form-field>
            }
            @default {
              <mat-form-field class="param">
                <mat-label>{{ p.label }}{{ p.required ? ' *' : '' }}</mat-label>
                <input matInput inputmode="decimal" [disabled]="disabled()" [ngModel]="text[p.name]"
                  (ngModelChange)="text[p.name] = $event" (blur)="emit()" (keyup.enter)="emit()"
                  [placeholder]="placeholder(p)" />
                @if (p.unit) { <span matTextSuffix>{{ p.unit }}</span> }
              </mat-form-field>
            }
          }
        }
      }
    </div>
  `,
  styles: [`.params { display: flex; flex-wrap: wrap; gap: 4px 12px; align-items: center; }
    .param { width: 180px; } .toggle { width: auto; margin-right: 12px; }`],
})
export class ParamInputsComponent implements OnChanges {
  defs = input.required<ParamDef[]>();
  values = input<ParamValues | null>(null);
  computedValues = input<ParamValues | null>(null);
  disabled = input(false);
  changed = output<ParamValues>();

  text: Record<string, string | boolean | null> = {};

  ngOnChanges(): void {
    const v = this.values() ?? {};
    this.text = {};
    for (const p of this.defs()) {
      if (p.derived) continue;
      const val = v[p.name];
      if (p.type === 'boolean') this.text[p.name] = val === true || val === 'true' || val === 1 || val === '1';
      else if (p.type === 'select') this.text[p.name] = val === null || val === undefined ? null : String(val);
      else this.text[p.name] = val === null || val === undefined || val === '' ? '' : formatNum(String(val), 4);
    }
  }

  placeholder(p: ParamDef): string {
    return p.default !== null && p.default !== undefined && typeof p.default !== 'boolean' ? `Por defecto: ${p.default}` : '';
  }

  display(v: unknown): string {
    return v === null || v === undefined ? '' : formatNum(String(v), 4);
  }

  /** Valores actuales normalizados. */
  current(): ParamValues {
    const out: ParamValues = {};
    for (const p of this.defs()) {
      if (p.derived) continue;
      const t = this.text[p.name];
      if (p.type === 'boolean') out[p.name] = !!t;
      else if (p.type === 'select') out[p.name] = t === null || t === undefined ? null : String(t);
      else {
        const n = parseDecimal(t as string);
        out[p.name] = n === null ? null : String(n);
      }
    }
    return out;
  }

  emit(): void {
    this.changed.emit(this.current());
  }
}

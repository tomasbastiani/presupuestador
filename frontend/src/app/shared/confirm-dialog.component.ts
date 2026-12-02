import { Component, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';

export interface ConfirmData {
  title: string;
  message?: string;
  confirm?: string;
  /** Si se define, pide un texto (por ejemplo, un motivo). */
  inputLabel?: string;
  inputValue?: string;
  inputRequired?: boolean;
  danger?: boolean;
}

/** Diálogo de confirmación genérico. Devuelve true, el texto ingresado, o undefined si se cancela. */
@Component({
  selector: 'app-confirm-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule],
  template: `
    <h2 mat-dialog-title>{{ data.title }}</h2>
    <mat-dialog-content>
      @if (data.message) { <p>{{ data.message }}</p> }
      @if (data.inputLabel) {
        <mat-form-field class="full">
          <mat-label>{{ data.inputLabel }}</mat-label>
          <textarea matInput rows="3" [(ngModel)]="value"></textarea>
        </mat-form-field>
      }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button [color]="data.danger ? 'warn' : 'primary'"
              [disabled]="!!data.inputRequired && !value.trim()"
              [mat-dialog-close]="data.inputLabel ? value : true">{{ data.confirm ?? 'Aceptar' }}</button>
    </mat-dialog-actions>
  `,
})
export class ConfirmDialogComponent {
  data = inject<ConfirmData>(MAT_DIALOG_DATA);
  value = this.data.inputValue ?? '';
}

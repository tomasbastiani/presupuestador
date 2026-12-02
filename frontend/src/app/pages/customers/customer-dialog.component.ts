import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { Customer } from '../../core/models';
import { CustomersService } from '../../core/customers.service';
import { errorMessage } from '../../core/notify.service';

@Component({
  selector: 'app-customer-dialog',
  standalone: true,
  imports: [ReactiveFormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule],
  template: `
    <h2 mat-dialog-title>{{ data?.id ? 'Editar cliente' : 'Nuevo cliente' }}</h2>
    <mat-dialog-content>
      <form [formGroup]="form" class="grid">
        <mat-form-field class="span2"><mat-label>Nombre</mat-label><input matInput formControlName="name" cdkFocusInitial /></mat-form-field>
        <mat-form-field><mat-label>Email</mat-label><input matInput formControlName="email" type="email" /></mat-form-field>
        <mat-form-field><mat-label>Teléfono</mat-label><input matInput formControlName="phone" /></mat-form-field>
        <mat-form-field class="span2"><mat-label>Dirección</mat-label><input matInput formControlName="address" /></mat-form-field>
        <mat-form-field><mat-label>CUIT</mat-label><input matInput formControlName="cuit" /></mat-form-field>
        <mat-form-field class="span2"><mat-label>Notas</mat-label><textarea matInput rows="2" formControlName="notes"></textarea></mat-form-field>
      </form>
      @if (error()) { <p class="err">{{ error() }}</p> }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" [disabled]="form.invalid || saving()" (click)="save()">Guardar</button>
    </mat-dialog-actions>
  `,
  styles: [`.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 12px; padding-top: 6px; } .span2 { grid-column: span 2; }
    @media (max-width: 600px) { .grid { grid-template-columns: 1fr; } .span2 { grid-column: span 1; } } .err { color: #c62828; }`],
})
export class CustomerDialogComponent {
  data = inject<Customer | null>(MAT_DIALOG_DATA, { optional: true });
  private ref = inject(MatDialogRef<CustomerDialogComponent>);
  private service = inject(CustomersService);
  saving = signal(false);
  error = signal('');

  form = inject(FormBuilder).group({
    name: [this.data?.name ?? '', Validators.required],
    email: [this.data?.email ?? '', Validators.email],
    phone: [this.data?.phone ?? ''],
    address: [this.data?.address ?? ''],
    cuit: [this.data?.cuit ?? ''],
    notes: [this.data?.notes ?? ''],
  });

  save(): void {
    this.saving.set(true);
    const value = this.form.getRawValue() as Partial<Customer>;
    const req = this.data?.id ? this.service.update(this.data.id, value) : this.service.create(value);
    req.subscribe({
      next: (c) => this.ref.close(c),
      error: (e) => { this.error.set(errorMessage(e)); this.saving.set(false); },
    });
  }
}

import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AuthService } from '../../core/auth.service';
import { errorMessage } from '../../core/notify.service';

@Component({
  selector: 'app-register',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, MatCardModule, MatFormFieldModule, MatInputModule, MatButtonModule, MatProgressBarModule],
  template: `
    <div class="auth-wrap">
      <mat-card class="auth-card">
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        <mat-card-header>
          <mat-card-title>Registrá tu empresa</mat-card-title>
          <mat-card-subtitle>Se crea con un catálogo de ejemplo de pintura y Durlock</mat-card-subtitle>
        </mat-card-header>
        <mat-card-content>
          <form [formGroup]="form" (ngSubmit)="submit()">
            <mat-form-field class="full"><mat-label>Nombre de la empresa</mat-label><input matInput formControlName="company_name" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Tu nombre</mat-label><input matInput formControlName="name" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Email</mat-label><input matInput type="email" formControlName="email" autocomplete="username" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Contraseña (mín. 8)</mat-label><input matInput type="password" formControlName="password" autocomplete="new-password" /></mat-form-field>
            <mat-form-field class="full"><mat-label>Repetir contraseña</mat-label><input matInput type="password" formControlName="password_confirmation" autocomplete="new-password" /></mat-form-field>
            @if (error()) { <p class="error">{{ error() }}</p> }
            <button mat-flat-button color="primary" class="full" [disabled]="form.invalid || loading()">Crear cuenta</button>
          </form>
          <p class="alt">¿Ya tenés cuenta? <a routerLink="/login">Ingresá</a></p>
        </mat-card-content>
      </mat-card>
    </div>
  `,
  styleUrl: './auth.scss',
})
export class RegisterComponent {
  private fb = inject(FormBuilder);
  private auth = inject(AuthService);
  private router = inject(Router);
  loading = signal(false);
  error = signal('');

  form = this.fb.nonNullable.group({
    company_name: ['', Validators.required],
    name: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(8)]],
    password_confirmation: ['', Validators.required],
  });

  submit(): void {
    if (this.form.invalid) return;
    this.loading.set(true);
    this.error.set('');
    this.auth.register(this.form.getRawValue()).subscribe({
      next: () => this.router.navigate(['/']),
      error: (e) => { this.error.set(errorMessage(e, 'No se pudo registrar.')); this.loading.set(false); },
    });
  }
}

import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { MatSnackBar } from '@angular/material/snack-bar';

@Injectable({ providedIn: 'root' })
export class NotifyService {
  private snack = inject(MatSnackBar);

  ok(message: string): void {
    this.snack.open(message, 'OK', { duration: 3000 });
  }

  error(err: unknown, fallback = 'Ocurrió un error. Probá de nuevo.'): void {
    this.snack.open(errorMessage(err, fallback), 'Cerrar', { duration: 6000, panelClass: 'snack-error' });
  }
}

/** Extrae un mensaje legible de una respuesta de error de Laravel. */
export function errorMessage(err: unknown, fallback = 'Ocurrió un error.'): string {
  if (err instanceof HttpErrorResponse) {
    if (err.status === 0) return 'No se pudo conectar con el servidor.';
    const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
    if (body?.errors) {
      const first = Object.values(body.errors)[0];
      if (first?.length) return first[0];
    }
    if (body?.message) return body.message;
  }
  return fallback;
}

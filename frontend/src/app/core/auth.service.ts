import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { Company, User } from './models';

interface AuthResponse { token: string; user: User; company: Company }

const TOKEN_KEY = 'presupuestador.token';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private http = inject(HttpClient);
  private router = inject(Router);

  readonly user = signal<User | null>(null);
  readonly company = signal<Company | null>(null);
  readonly isLoggedIn = computed(() => this.user() !== null);
  readonly isOwner = computed(() => this.user()?.role === 'owner');

  get token(): string | null {
    try { return localStorage.getItem(TOKEN_KEY); } catch { return null; }
  }

  private setToken(token: string | null): void {
    try {
      if (token) localStorage.setItem(TOKEN_KEY, token); else localStorage.removeItem(TOKEN_KEY);
    } catch { /* almacenamiento no disponible */ }
  }

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http.post<AuthResponse>('/api/v1/auth/login', { email, password }).pipe(tap((r) => this.handle(r)));
  }

  register(data: { company_name: string; name: string; email: string; password: string; password_confirmation: string }): Observable<AuthResponse> {
    return this.http.post<AuthResponse>('/api/v1/auth/register', data).pipe(tap((r) => this.handle(r)));
  }

  /** Recupera la sesión desde el token guardado. Devuelve false si no hay sesión válida. */
  async restore(): Promise<boolean> {
    if (this.user()) return true;
    if (!this.token) return false;
    try {
      const me = await new Promise<{ user: User; company: Company }>((resolve, reject) =>
        this.http.get<{ user: User; company: Company }>('/api/v1/auth/me').subscribe({ next: resolve, error: reject }));
      this.user.set(me.user);
      this.company.set(me.company);
      return true;
    } catch {
      this.clear();
      return false;
    }
  }

  logout(): void {
    if (this.token) {
      this.http.post('/api/v1/auth/logout', {}).subscribe({ error: () => undefined });
    }
    this.clear();
    this.router.navigate(['/login']);
  }

  clear(): void {
    this.setToken(null);
    this.user.set(null);
    this.company.set(null);
  }

  private handle(r: AuthResponse): void {
    this.setToken(r.token);
    this.user.set(r.user);
    this.company.set(r.company);
  }
}

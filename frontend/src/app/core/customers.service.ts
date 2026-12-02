import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Customer, Paginated } from './models';

@Injectable({ providedIn: 'root' })
export class CustomersService {
  private http = inject(HttpClient);
  private base = '/api/v1/customers';

  list(params: { q?: string; page?: number; per_page?: number } = {}) {
    return this.http.get<Paginated<Customer>>(this.base, { params: clean(params) });
  }
  get(id: number) { return this.http.get<Customer>(`${this.base}/${id}`); }
  create(data: Partial<Customer>) { return this.http.post<Customer>(this.base, data); }
  update(id: number, data: Partial<Customer>) { return this.http.put<Customer>(`${this.base}/${id}`, data); }
  remove(id: number) { return this.http.delete(`${this.base}/${id}`); }
}

export function clean(params: object): Record<string, string> {
  const out: Record<string, string> = {};
  for (const [k, v] of Object.entries(params)) {
    if (v !== null && v !== undefined && v !== '') out[k] = String(v);
  }
  return out;
}

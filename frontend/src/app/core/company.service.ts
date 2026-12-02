import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Company, Dashboard, Paginated, User } from './models';

@Injectable({ providedIn: 'root' })
export class CompanyService {
  private http = inject(HttpClient);

  dashboard() { return this.http.get<Dashboard>('/api/v1/dashboard'); }

  get() { return this.http.get<Company>('/api/v1/company'); }
  /** Usa multipart para poder subir el logo. */
  update(data: Partial<Company>, logo?: File | null, removeLogo = false) {
    const fd = new FormData();
    for (const [k, v] of Object.entries(data)) {
      if (v === null || v === undefined || ['id', 'slug', 'logo_path', 'logo_url', 'currency'].includes(k)) continue;
      fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
    }
    if (logo) fd.append('logo', logo);
    if (removeLogo) fd.append('remove_logo', '1');
    return this.http.post<Company>('/api/v1/company', fd);
  }
  logo() { return this.http.get('/api/v1/company/logo', { responseType: 'blob' }); }

  users() { return this.http.get<Paginated<User>>('/api/v1/users', { params: { per_page: '100' } }); }
  saveUser(u: Partial<User> & { password?: string }) {
    return u.id ? this.http.put<User>(`/api/v1/users/${u.id}`, u) : this.http.post<User>('/api/v1/users', u);
  }
  deactivateUser(id: number) { return this.http.delete(`/api/v1/users/${id}`); }
}

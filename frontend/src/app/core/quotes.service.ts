import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Paginated, Quote, QuoteStatus, QuoteSummary } from './models';
import { clean } from './customers.service';

export interface QuoteFilters { status?: string; customer_id?: number | null; from?: string; to?: string; q?: string; page?: number; expiring?: boolean }

@Injectable({ providedIn: 'root' })
export class QuotesService {
  private http = inject(HttpClient);
  private base = '/api/v1/quotes';

  list(f: QuoteFilters = {}) {
    return this.http.get<Paginated<QuoteSummary>>(this.base, { params: clean({ ...f, expiring: f.expiring ? 1 : '' }) });
  }
  get(id: number) { return this.http.get<Quote>(`${this.base}/${id}`); }
  create(data: { customer_id?: number | null; title?: string | null } = {}) { return this.http.post<Quote>(this.base, data); }
  update(id: number, data: Partial<Quote>) { return this.http.put<Quote>(`${this.base}/${id}`, data); }
  remove(id: number) { return this.http.delete(`${this.base}/${id}`); }
  recalculate(id: number, priceDate?: string) { return this.http.post<Quote>(`${this.base}/${id}/recalculate`, priceDate ? { price_date: priceDate } : {}); }

  addItem(id: number, data: { work_item_id?: number; parameters?: Record<string, unknown>; description?: string; quantity?: number; unit?: string }) {
    return this.http.post<Quote>(`${this.base}/${id}/items`, data);
  }
  updateItem(id: number, itemId: number, data: { parameters?: Record<string, unknown>; notes?: string | null; description?: string; quantity?: number; unit?: string }) {
    return this.http.put<Quote>(`${this.base}/${id}/items/${itemId}`, data);
  }
  deleteItem(id: number, itemId: number) { return this.http.delete<Quote>(`${this.base}/${id}/items/${itemId}`); }
  addLine(id: number, itemId: number, data: { description: string; quantity: number; unit?: string; unit_price: number }) {
    return this.http.post<Quote>(`${this.base}/${id}/items/${itemId}/lines`, data);
  }
  overrideLine(lineId: number, data: { packs?: number | null; quantity?: number | null; unit_price?: number | null; override_reason?: string; description?: string }) {
    return this.http.patch<Quote>(`/api/v1/quote-lines/${lineId}`, data);
  }
  revertLine(lineId: number) { return this.http.delete<Quote>(`/api/v1/quote-lines/${lineId}`); }

  // Interpretación (etapa 5)
  interpret(data: { text?: string; file?: File | null; customer_id?: number | null; title?: string }) {
    const fd = new FormData();
    if (data.text) fd.append('text', data.text);
    if (data.file) fd.append('file', data.file);
    if (data.customer_id) fd.append('customer_id', String(data.customer_id));
    if (data.title) fd.append('title', data.title);
    return this.http.post<Quote>(`${this.base}/interpret`, fd);
  }
  updateAssumption(id: number, data: { status?: string; value?: string | number | boolean | null; text?: string; show_in_pdf?: boolean }) {
    return this.http.patch<Quote>(`/api/v1/quote-assumptions/${id}`, data);
  }
  resolveUnrecognized(id: number, resolved = true) { return this.http.patch<Quote>(`/api/v1/quote-unrecognized/${id}`, { resolved }); }
  resolveQuestion(id: number, resolved = true) { return this.http.patch<Quote>(`/api/v1/quote-questions/${id}`, { resolved }); }

  // Ciclo comercial (etapa 6)
  generatePdf(id: number) { return this.http.post<{ url: string }>(`${this.base}/${id}/pdf`, {}); }
  downloadPdf(id: number) { return this.http.get(`${this.base}/${id}/pdf`, { responseType: 'blob' }); }
  sourcePdf(id: number) { return this.http.get(`${this.base}/${id}/source-pdf`, { responseType: 'blob' }); }
  send(id: number, data: { email?: string; message?: string }) { return this.http.post<Quote>(`${this.base}/${id}/send`, data); }
  setStatus(id: number, status: QuoteStatus, note?: string) { return this.http.patch<Quote>(`${this.base}/${id}/status`, { status, note }); }
  newVersion(id: number) { return this.http.post<Quote>(`${this.base}/${id}/new-version`, {}); }
  duplicate(id: number) { return this.http.post<Quote>(`${this.base}/${id}/duplicate`, {}); }
  addNote(id: number, body: string) { return this.http.post<Quote>(`${this.base}/${id}/notes`, { body }); }
}

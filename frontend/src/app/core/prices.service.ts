import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { PriceImport, PriceRow } from './models';
import { clean } from './customers.service';

export interface BulkAdjustResult { count: number; rows: { code: string; name: string; price_before: string; price_after: string }[] }

@Injectable({ providedIn: 'root' })
export class PricesService {
  private http = inject(HttpClient);
  private api = '/api/v1';

  list(params: { type?: string; trade_id?: number; stale?: boolean } = {}) {
    return this.http.get<{ data: PriceRow[]; example_prices: boolean; stale_price_days: number }>(`${this.api}/prices`, {
      params: clean({ type: params.type, trade_id: params.trade_id, stale: params.stale ? 1 : '' }),
    });
  }
  create(data: { priceable_type: string; priceable_id: number; price: number; valid_from: string }) {
    return this.http.post(`${this.api}/prices`, data);
  }
  bulkAdjust(data: { percent: number; trade_id?: number | null; priceable_type?: string | null; valid_from: string; preview: boolean }) {
    return this.http.post<BulkAdjustResult>(`${this.api}/prices/bulk-adjust`, data);
  }
  imports() { return this.http.get<{ data: PriceImport[] }>(`${this.api}/price-imports`); }
  upload(file: File, validFrom: string) {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('valid_from', validFrom);
    return this.http.post<PriceImport>(`${this.api}/price-imports`, fd);
  }
  apply(id: number) { return this.http.post<PriceImport>(`${this.api}/price-imports/${id}/apply`, {}); }
  rollback(id: number) { return this.http.post<PriceImport>(`${this.api}/price-imports/${id}/rollback`, {}); }
  template() { return this.http.get(`${this.api}/price-imports/template`, { responseType: 'blob' }); }
}

export function today(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function downloadBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

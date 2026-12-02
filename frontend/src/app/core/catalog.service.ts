import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { ConsumptionRule, LaborTask, Material, Trade, WorkItem } from './models';
import { clean } from './customers.service';

export interface TestResult {
  params: Record<string, string | boolean | null>;
  defaults_used: Record<string, unknown>;
  quantity: string;
  unit: string;
  description: string;
  lines: { kind: string; description: string; unit: string; quantity: string; packs: string | null; pack_label: string | null; hours: string | null; unit_price: string; subtotal: string; explanation: string; price_missing: boolean; price_is_stale: boolean }[];
  totals: { materials: string; labor: string; cost: string; hours: string };
}

export interface FormulaCheck { valid: boolean; error: string | null; variables: string[]; allowed_variables: string[] }

@Injectable({ providedIn: 'root' })
export class CatalogService {
  private http = inject(HttpClient);
  private api = '/api/v1';

  trades(activeOnly = false) { return this.http.get<{ data: Trade[] }>(`${this.api}/trades`, { params: clean({ active: activeOnly ? 1 : '' }) }); }
  saveTrade(t: Partial<Trade>) { return t.id ? this.http.put<Trade>(`${this.api}/trades/${t.id}`, t) : this.http.post<Trade>(`${this.api}/trades`, t); }
  deleteTrade(id: number) { return this.http.delete<{ message?: string }>(`${this.api}/trades/${id}`); }

  materials(tradeId?: number) { return this.http.get<{ data: Material[] }>(`${this.api}/materials`, { params: clean({ trade_id: tradeId }) }); }
  saveMaterial(m: Partial<Material> & { price?: number | null; valid_from?: string }) { return m.id ? this.http.put<Material>(`${this.api}/materials/${m.id}`, m) : this.http.post<Material>(`${this.api}/materials`, m); }
  deleteMaterial(id: number) { return this.http.delete<{ message?: string }>(`${this.api}/materials/${id}`); }

  laborTasks(tradeId?: number) { return this.http.get<{ data: LaborTask[] }>(`${this.api}/labor-tasks`, { params: clean({ trade_id: tradeId }) }); }
  saveLaborTask(t: Partial<LaborTask> & { price?: number | null; valid_from?: string }) { return t.id ? this.http.put<LaborTask>(`${this.api}/labor-tasks/${t.id}`, t) : this.http.post<LaborTask>(`${this.api}/labor-tasks`, t); }
  deleteLaborTask(id: number) { return this.http.delete<{ message?: string }>(`${this.api}/labor-tasks/${id}`); }

  workItems(params: { trade_id?: number; active?: boolean } = {}) {
    return this.http.get<{ data: WorkItem[] }>(`${this.api}/work-items`, { params: clean({ trade_id: params.trade_id, active: params.active ? 1 : '' }) });
  }
  workItem(id: number) { return this.http.get<WorkItem>(`${this.api}/work-items/${id}`); }
  saveWorkItem(w: Partial<WorkItem>) { return w.id ? this.http.put<WorkItem>(`${this.api}/work-items/${w.id}`, w) : this.http.post<WorkItem>(`${this.api}/work-items`, w); }
  deleteWorkItem(id: number) { return this.http.delete<{ message?: string }>(`${this.api}/work-items/${id}`); }
  testWorkItem(id: number, parameters: Record<string, unknown>) { return this.http.post<TestResult>(`${this.api}/work-items/${id}/test`, { parameters }); }

  saveRule(workItemId: number, r: Partial<ConsumptionRule>) {
    return r.id ? this.http.put<ConsumptionRule>(`${this.api}/work-items/${workItemId}/rules/${r.id}`, r) : this.http.post<ConsumptionRule>(`${this.api}/work-items/${workItemId}/rules`, r);
  }
  deleteRule(workItemId: number, id: number) { return this.http.delete(`${this.api}/work-items/${workItemId}/rules/${id}`); }

  validateFormula(expression: string, opts: { work_item_id?: number; trade_id?: number; names?: string[] }) {
    return this.http.post<FormulaCheck>(`${this.api}/formulas/validate`, { expression, ...opts });
  }
}

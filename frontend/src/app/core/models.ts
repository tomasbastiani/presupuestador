export type Role = 'owner' | 'estimator';
export type QuoteStatus = 'draft' | 'sent' | 'accepted' | 'rejected' | 'expired';

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface User {
  id: number;
  company_id: number;
  name: string;
  email: string;
  role: Role;
  is_active: boolean;
}

export interface Company {
  id: number;
  name: string;
  slug: string;
  cuit: string | null;
  address: string | null;
  phone: string | null;
  email: string | null;
  logo_path: string | null;
  logo_url: string | null;
  primary_color: string;
  currency: string;
  default_margin_pct: string;
  iva_pct: string;
  prices_include_iva: boolean;
  quote_validity_days: number;
  stale_price_days: number;
  work_hours_per_day: string;
  quote_number_prefix: string;
  payment_terms_text: string | null;
  general_conditions_text: string | null;
}

export interface Customer {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  address: string | null;
  cuit: string | null;
  notes: string | null;
  quotes_count?: number;
  quotes?: QuoteSummary[];
}

export interface Trade {
  id: number;
  code: string;
  name: string;
  sequence: number;
  default_crew_size: number;
  constants: Record<string, number | string | boolean> | null;
  is_active: boolean;
}

export interface CurrentPrice {
  price: string;
  valid_from: string;
  source: string;
  is_stale: boolean;
}

export interface Material {
  id: number;
  trade_id: number | null;
  code: string;
  name: string;
  unit: string;
  pack_size: string;
  pack_label: string | null;
  is_active: boolean;
  current_price?: CurrentPrice | null;
}

export interface LaborTask {
  id: number;
  trade_id: number;
  code: string;
  name: string;
  unit: string;
  hours_per_unit: string;
  is_active: boolean;
  current_price?: CurrentPrice | null;
}

export interface ParamOption { value: number | string; label: string }

export interface ParamDef {
  name: string;
  label: string;
  type: 'number' | 'integer' | 'boolean' | 'select';
  unit?: string | null;
  default?: number | string | boolean | null;
  required?: boolean;
  min?: number | null;
  max?: number | null;
  options?: ParamOption[] | null;
  derived?: string | null;
}

export interface ConsumptionRule {
  id: number;
  work_item_id: number;
  kind: 'material' | 'labor';
  material_id: number | null;
  labor_task_id: number | null;
  formula: string;
  waste_pct: string;
  condition: string | null;
  explanation_template: string | null;
  sort_order: number;
  material?: Material | null;
  labor_task?: LaborTask | null;
}

export interface WorkItem {
  id: number;
  trade_id: number;
  code: string;
  name: string;
  description_template: string | null;
  measure_unit: string;
  quantity_formula: string;
  parameters: ParamDef[];
  keywords: string[];
  is_active: boolean;
  trade?: Trade;
  rules?: ConsumptionRule[];
}

export interface PriceRow {
  priceable_type: 'material' | 'labor_task';
  priceable_id: number;
  code: string;
  name: string;
  unit: string;
  pack_label: string | null;
  trade_id: number | null;
  trade_name: string | null;
  current: CurrentPrice | null;
  history: { id: number; price: string; valid_from: string; source: string }[];
}

export interface PriceImport {
  id: number;
  status: 'preview' | 'applied' | 'rolled_back' | 'failed';
  valid_from: string;
  rows_total: number;
  rows_ok: number;
  rows_error: number;
  errors: { row: number; message: string }[] | null;
  preview?: { row: number; tipo: string; codigo: string; nombre: string; precio_actual: string | null; precio_nuevo: string }[];
  created_at: string;
}

export interface QuoteLine {
  id: number;
  quote_item_id: number;
  kind: 'material' | 'labor' | 'other';
  consumption_rule_id: number | null;
  material_id: number | null;
  labor_task_id: number | null;
  description: string;
  unit: string | null;
  quantity_raw: string;
  waste_pct: string;
  quantity: string;
  packs: string | null;
  hours: string | null;
  unit_price: string;
  price_valid_from: string | null;
  price_is_stale: boolean;
  price_missing: boolean;
  subtotal: string;
  explanation: string | null;
  is_override: boolean;
  override_reason: string | null;
  pack_label?: string | null;
}

export interface QuoteItem {
  id: number;
  work_item_id: number | null;
  description: string;
  parameters: Record<string, number | string | boolean | null> | null;
  quantity: string;
  unit: string | null;
  sort_order: number;
  notes: string | null;
  lines: QuoteLine[];
  work_item?: WorkItem | null;
  subtotal?: string;
}

export interface Assumption {
  id: number;
  quote_item_id: number | null;
  parameter: string | null;
  value: string | null;
  text: string;
  source: 'ai' | 'rule' | 'user';
  status: 'suggested' | 'confirmed' | 'corrected';
  confidence: string | null;
  show_in_pdf: boolean;
}

export interface Unrecognized { id: number; text: string; reason: string | null; resolved: boolean }
export interface Question { id: number; text: string; resolved: boolean }

export interface ScheduleEntry { trade_code: string; trade_name: string; hours: string; crew_size: number; days: number; start_day: number; end_day: number }

export interface QuoteAlert { type: 'missing_price' | 'stale_price' | 'expired' | 'unconfirmed'; message: string; line_id?: number }

export interface QuoteSummary {
  id: number;
  number: string;
  version: number;
  title: string | null;
  status: QuoteStatus;
  total: string;
  created_at: string;
  valid_until: string | null;
  customer?: Customer | null;
  customer_id?: number | null;
}

export interface Quote extends QuoteSummary {
  customer_id: number | null;
  parent_quote_id: number | null;
  source_text: string | null;
  has_source_pdf: boolean;
  price_date: string;
  margin_pct: string;
  iva_pct: string;
  subtotal_materials: string;
  subtotal_labor: string;
  subtotal_other: string;
  cost_total: string;
  margin_amount: string;
  net_total: string;
  iva_amount: string;
  labor_hours_total: string;
  estimated_days: number;
  pdf_detail_level: 'summary' | 'detailed';
  technical_notes: string | null;
  sent_at: string | null;
  decided_at: string | null;
  ai_driver: string | null;
  ai_tokens_in: number | null;
  ai_tokens_out: number | null;
  ai_cost_usd: string | null;
  items: QuoteItem[];
  assumptions: Assumption[];
  unrecognized: Unrecognized[];
  questions: Question[];
  alerts: QuoteAlert[];
  schedule: ScheduleEntry[];
  status_history?: { id: number; from_status: string | null; to_status: string; created_at: string; user?: { name: string } }[];
  notes?: { id: number; body: string; created_at: string; user?: { name: string } }[];
  versions?: { id: number; number: string; version: number; status: QuoteStatus }[];
  can_send: boolean;
}

export interface Dashboard {
  month: { label: string; created: number; sent: number; accepted: number; rejected: number; acceptance_rate: number | null };
  amounts: { quoted: string; accepted: string };
  avg_hours_to_send: number | null;
  top_work_items: { code: string; name: string; count: number }[];
  stale_prices: number;
  expiring_soon: QuoteSummary[];
  example_prices: boolean;
}

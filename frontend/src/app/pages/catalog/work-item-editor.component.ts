import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatTableModule } from '@angular/material/table';
import { Subject, debounceTime, forkJoin, switchMap } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { CatalogService, FormulaCheck, TestResult } from '../../core/catalog.service';
import { AuthService } from '../../core/auth.service';
import { NotifyService, errorMessage } from '../../core/notify.service';
import { ConsumptionRule, LaborTask, Material, ParamDef, Trade, WorkItem } from '../../core/models';
import { ArsPipe, NumPipe, formatNum, parseDecimal } from '../../core/format';
import { ParamInputsComponent, ParamValues } from '../../shared/param-inputs.component';
import { ExampleBannerComponent } from '../../shared/example-banner.component';

interface ParamRow { extra?: Record<string, unknown>; name: string; label: string; type: string; unit: string; default: string; required: boolean; min: string; max: string; options: string; derived: string }
interface RuleRow extends Partial<ConsumptionRule> { check?: FormulaCheck | null; condCheck?: FormulaCheck | null; wasteText?: string; dirty?: boolean }

@Component({
  selector: 'app-work-item-editor',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule, MatTooltipModule, MatTableModule, ArsPipe, NumPipe, ParamInputsComponent, ExampleBannerComponent],
  templateUrl: './work-item-editor.component.html',
  styleUrl: './work-item-editor.component.scss',
})
export class WorkItemEditorComponent implements OnInit {
  id = input<string>();
  private catalog = inject(CatalogService);
  private notify = inject(NotifyService);
  private router = inject(Router);
  auth = inject(AuthService);

  trades = signal<Trade[]>([]);
  materials = signal<Material[]>([]);
  tasks = signal<LaborTask[]>([]);
  item = signal<WorkItem | null>(null);
  isNew = computed(() => !this.id() || this.id() === 'new');
  readonly = computed(() => !this.auth.isOwner());

  // Datos editables
  form = { trade_id: null as number | null, code: '', name: '', description_template: '', measure_unit: 'm2', quantity_formula: '', keywords: '', is_active: true };
  params: ParamRow[] = [];
  rules = signal<RuleRow[]>([]);
  qtyCheck = signal<FormulaCheck | null>(null);
  saving = signal(false);
  formErrors = signal<string[]>([]);

  // Probador
  testValues: ParamValues = {};
  testResult = signal<TestResult | null>(null);
  testError = signal('');
  testCols = ['description', 'quantity', 'packs', 'price', 'subtotal'];

  private formulaCheck$ = new Subject<{ target: 'qty' | 'rule' | 'cond'; row?: RuleRow; expr: string }>();

  constructor() {
    this.formulaCheck$.pipe(
      debounceTime(350),
      switchMap((req) => {
        const names = [...this.params.map((p) => p.name).filter(Boolean), ...this.constantNames(), ...(req.target === 'qty' ? [] : ['quantity'])];
        return this.catalog.validateFormula(req.expr, { names }).pipe(
          // devolver el pedido junto con el resultado
          switchMap((res) => [{ req, res }]),
        );
      }),
      takeUntilDestroyed(),
    ).subscribe(({ req, res }) => {
      if (req.target === 'qty') this.qtyCheck.set(res);
      else if (req.row) {
        if (req.target === 'rule') req.row.check = res; else req.row.condCheck = res;
        this.rules.set([...this.rules()]);
      }
    });
  }

  ngOnInit(): void {
    forkJoin([this.catalog.trades(), this.catalog.materials(), this.catalog.laborTasks()]).subscribe(([t, m, l]) => {
      this.trades.set(t.data); this.materials.set(m.data); this.tasks.set(l.data);
    });
    if (!this.isNew()) this.load();
  }

  load(): void {
    this.catalog.workItem(+this.id()!).subscribe({
      next: (w) => this.setItem(w),
      error: (e) => this.notify.error(e),
    });
  }

  private setItem(w: WorkItem): void {
    this.item.set(w);
    this.form = {
      trade_id: w.trade_id, code: w.code, name: w.name, description_template: w.description_template ?? '', measure_unit: w.measure_unit,
      quantity_formula: w.quantity_formula, keywords: (w.keywords ?? []).join(', '), is_active: w.is_active,
    };
    this.params = (w.parameters ?? []).map((p) => ({
      extra: Object.fromEntries(Object.entries(p).filter(([k]) => ['keywords', 'covered_area_factor', 'silent_default'].includes(k))),
      name: p.name, label: p.label, type: p.type ?? 'number', unit: p.unit ?? '', default: p.default === null || p.default === undefined ? '' : String(p.default),
      required: !!p.required, min: p.min?.toString() ?? '', max: p.max?.toString() ?? '',
      options: (p.options ?? []).map((o) => `${o.value}:${o.label}`).join(', '), derived: p.derived ?? '',
    }));
    this.rules.set((w.rules ?? []).map((r) => ({ ...r, wasteText: formatNum(r.waste_pct), check: null, condCheck: null })));
    this.testValues = {};
    this.testResult.set(null);
  }

  constantNames(): string[] {
    const t = this.trades().find((x) => x.id === this.form.trade_id);
    return Object.keys(t?.constants ?? {});
  }

  paramDefs(): ParamDef[] { return this.buildParams(); }

  checkQty(): void { if (this.form.quantity_formula.trim()) this.formulaCheck$.next({ target: 'qty', expr: this.form.quantity_formula }); }
  checkRule(r: RuleRow, target: 'rule' | 'cond'): void {
    r.dirty = true;
    const expr = target === 'rule' ? r.formula : r.condition;
    if (expr?.trim()) this.formulaCheck$.next({ target, row: r, expr });
    else if (target === 'cond') r.condCheck = null;
  }

  addParam(): void { this.params.push({ name: '', label: '', type: 'number', unit: '', default: '', required: false, min: '', max: '', options: '', derived: '' }); }
  removeParam(i: number): void { this.params.splice(i, 1); }
  moveParam(i: number, d: number): void {
    const j = i + d; if (j < 0 || j >= this.params.length) return;
    [this.params[i], this.params[j]] = [this.params[j], this.params[i]];
  }

  private buildParams(): ParamDef[] {
    return this.params.filter((p) => p.name.trim()).map((p) => {
      const def: ParamDef = { ...(p.extra ?? {}), name: p.name.trim(), label: p.label.trim() || p.name.trim(), type: (p.type as ParamDef['type']) ?? 'number', unit: p.unit || null };
      if (p.derived.trim()) return { ...def, derived: p.derived.trim() };
      def.required = p.required;
      if (p.type === 'boolean') def.default = p.default === 'true';
      else if (p.default.trim() === '') def.default = null;
      else def.default = parseDecimal(p.default) ?? p.default.trim();
      def.min = parseDecimal(p.min);
      def.max = parseDecimal(p.max);
      if (p.type === 'select') {
        def.options = p.options.split(',').map((s) => s.trim()).filter(Boolean).map((s) => {
          const [v, ...l] = s.split(':');
          const num = parseDecimal(v);
          return { value: num ?? v.trim(), label: (l.join(':') || v).trim() };
        });
      }
      return def;
    });
  }

  save(): void {
    this.saving.set(true);
    this.formErrors.set([]);
    const payload: Partial<WorkItem> = {
      id: this.isNew() ? undefined : +this.id()!,
      trade_id: this.form.trade_id!, code: this.form.code.trim(), name: this.form.name.trim(), description_template: this.form.description_template,
      measure_unit: this.form.measure_unit, quantity_formula: this.form.quantity_formula.trim(), parameters: this.buildParams(),
      keywords: this.form.keywords.split(',').map((k) => k.trim()).filter(Boolean), is_active: this.form.is_active,
    };
    this.catalog.saveWorkItem(payload).subscribe({
      next: (w) => {
        this.saving.set(false);
        this.notify.ok('Partida guardada.');
        if (this.isNew()) this.router.navigate(['/catalog/work-items', w.id]);
        else this.load();
      },
      error: (e) => {
        this.saving.set(false);
        const errs = (e?.error?.errors ?? {}) as Record<string, string[]>;
        this.formErrors.set(Object.values(errs).flat().length ? Object.values(errs).flat() : [errorMessage(e)]);
      },
    });
  }

  addRule(kind: 'material' | 'labor'): void {
    this.rules.set([...this.rules(), { kind, formula: '', waste_pct: '0', wasteText: '0', condition: '', explanation_template: '', material_id: null, labor_task_id: null, dirty: true }]);
  }

  saveRule(r: RuleRow): void {
    const wi = this.item();
    if (!wi) return;
    const payload: Partial<ConsumptionRule> = {
      id: r.id, kind: r.kind, material_id: r.material_id ?? null, labor_task_id: r.labor_task_id ?? null, formula: r.formula ?? '',
      waste_pct: String(parseDecimal(r.wasteText ?? '0') ?? 0), condition: r.condition || null, explanation_template: r.explanation_template || null,
      sort_order: r.sort_order,
    };
    this.catalog.saveRule(wi.id, payload).subscribe({
      next: () => { this.notify.ok('Regla guardada.'); this.load(); },
      error: (e) => this.notify.error(e),
    });
  }

  deleteRule(r: RuleRow): void {
    const wi = this.item();
    if (!r.id || !wi) { this.rules.set(this.rules().filter((x) => x !== r)); return; }
    this.catalog.deleteRule(wi.id, r.id).subscribe({ next: () => { this.notify.ok('Regla eliminada.'); this.load(); }, error: (e) => this.notify.error(e) });
  }

  ruleTarget(r: RuleRow): string {
    if (r.kind === 'material') {
      const m = this.materials().find((x) => x.id === r.material_id);
      return m ? `${m.unit} (${m.pack_label ?? m.pack_size})` : '';
    }
    const t = this.tasks().find((x) => x.id === r.labor_task_id);
    return t ? `${t.unit} · ${formatNum(t.hours_per_unit, 4)} h/${t.unit}` : '';
  }

  runTest(values?: ParamValues): void {
    if (values) this.testValues = values;
    const wi = this.item();
    if (!wi) return;
    this.testError.set('');
    this.catalog.testWorkItem(wi.id, this.testValues).subscribe({
      next: (r) => this.testResult.set(r),
      error: (e) => { this.testResult.set(null); this.testError.set(errorMessage(e)); },
    });
  }
}

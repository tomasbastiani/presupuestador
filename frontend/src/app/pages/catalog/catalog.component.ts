import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { MatTabsModule } from '@angular/material/tabs';
import { MatTableModule } from '@angular/material/table';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatCardModule } from '@angular/material/card';
import { MatSelectModule } from '@angular/material/select';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatDialog } from '@angular/material/dialog';
import { Observable, forkJoin } from 'rxjs';
import { CatalogService } from '../../core/catalog.service';
import { AuthService } from '../../core/auth.service';
import { NotifyService } from '../../core/notify.service';
import { LaborTask, Material, Trade, WorkItem } from '../../core/models';
import { ArsPipe, DatePipeAr, NumPipe } from '../../core/format';
import { FormDialogComponent, FormField } from '../../shared/form-dialog.component';
import { ExampleBannerComponent } from '../../shared/example-banner.component';
import { today } from '../../core/prices.service';

@Component({
  selector: 'app-catalog',
  standalone: true,
  imports: [RouterLink, FormsModule, MatTabsModule, MatTableModule, MatButtonModule, MatIconModule, MatCardModule, MatSelectModule, MatFormFieldModule, MatTooltipModule, ArsPipe, NumPipe, DatePipeAr, ExampleBannerComponent],
  templateUrl: './catalog.component.html',
  styles: [`.inactive { opacity: .5; } code { font-size: 12px; background: #f3efe9; padding: 1px 5px; border-radius: 4px; }
    .filter { width: 220px; } .stale { color: #b45309; font-size: 12px; }`],
})
export class CatalogComponent implements OnInit {
  private catalog = inject(CatalogService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  auth = inject(AuthService);

  trades = signal<Trade[]>([]);
  workItems = signal<WorkItem[]>([]);
  materials = signal<Material[]>([]);
  tasks = signal<LaborTask[]>([]);
  tradeFilter = signal<number | null>(null);
  exampleCount = computed(() => [...this.materials(), ...this.tasks()].filter((m) => m.current_price?.source === 'seed_example').length);

  filteredWorkItems = computed(() => this.workItems().filter((w) => !this.tradeFilter() || w.trade_id === this.tradeFilter()));
  filteredMaterials = computed(() => this.materials().filter((w) => !this.tradeFilter() || w.trade_id === this.tradeFilter()));
  filteredTasks = computed(() => this.tasks().filter((w) => !this.tradeFilter() || w.trade_id === this.tradeFilter()));

  wiCols = ['code', 'name', 'trade', 'unit', 'rules', 'actions'];
  tradeCols = ['code', 'name', 'sequence', 'crew', 'constants', 'counts', 'actions'];
  matCols = ['code', 'name', 'unit', 'pack', 'price', 'actions'];
  taskCols = ['code', 'name', 'unit', 'hpu', 'price', 'actions'];

  ngOnInit(): void { this.load(); }

  load(): void {
    forkJoin([this.catalog.trades(), this.catalog.workItems(), this.catalog.materials(), this.catalog.laborTasks()]).subscribe({
      next: ([t, w, m, l]) => { this.trades.set(t.data); this.workItems.set(w.data); this.materials.set(m.data); this.tasks.set(l.data); },
      error: (e) => this.notify.error(e),
    });
  }

  tradeName(id: number | null): string { return this.trades().find((t) => t.id === id)?.name ?? '—'; }
  constantsText(t: Trade): string { return Object.entries(t.constants ?? {}).map(([k, v]) => `${k} = ${v}`).join(', ') || '—'; }

  private tradeOptions() { return this.trades().map((t) => ({ value: t.id, label: t.name })); }

  editTrade(t?: Trade): void {
    const fields: FormField[] = [
      { key: 'code', label: 'Código', type: 'text', required: true, hint: 'Ej.: pisos' },
      { key: 'name', label: 'Nombre', type: 'text', required: true },
      { key: 'sequence', label: 'Orden en cronograma', type: 'number', required: true },
      { key: 'default_crew_size', label: 'Personas por cuadrilla', type: 'number', required: true },
      { key: 'constants', label: 'Constantes (JSON)', type: 'json', hint: 'Ej.: {"alto_default": 2.6}' },
      { key: 'is_active', label: 'Activo', type: 'bool' },
    ];
    this.open(t ? 'Editar rubro' : 'Nuevo rubro', fields, t ?? { sequence: 40, default_crew_size: 2, constants: {}, is_active: true },
      (v) => this.catalog.saveTrade({ ...v, id: t?.id } as Partial<Trade>));
  }

  editMaterial(m?: Material): void {
    const fields: FormField[] = [
      { key: 'trade_id', label: 'Rubro', type: 'select', options: [{ value: null, label: 'Compartido' }, ...this.tradeOptions()] },
      { key: 'code', label: 'Código', type: 'text', required: true },
      { key: 'name', label: 'Nombre', type: 'text', required: true },
      { key: 'unit', label: 'Unidad de consumo', type: 'select', required: true, options: ['L', 'kg', 'm2', 'ml', 'u'].map((u) => ({ value: u, label: u })) },
      { key: 'pack_size', label: 'Tamaño de la presentación', type: 'number', required: true, hint: 'Ej.: 20 para lata de 20 L' },
      { key: 'pack_label', label: 'Presentación', type: 'text', hint: 'Ej.: lata 20 L' },
      { key: 'is_active', label: 'Activo', type: 'bool' },
      { key: 'price', label: 'Precio inicial por presentación', type: 'number', hidden: !!m },
      { key: 'valid_from', label: 'Vigente desde', type: 'date', hidden: !!m },
    ];
    this.open(m ? 'Editar material' : 'Nuevo material', fields, m ?? { pack_size: 1, unit: 'u', is_active: true, trade_id: this.tradeFilter(), valid_from: today() },
      (v) => this.catalog.saveMaterial({ ...v, id: m?.id } as Partial<Material>));
  }

  editTask(t?: LaborTask): void {
    const fields: FormField[] = [
      { key: 'trade_id', label: 'Rubro', type: 'select', required: true, options: this.tradeOptions() },
      { key: 'code', label: 'Código', type: 'text', required: true },
      { key: 'name', label: 'Nombre', type: 'text', required: true },
      { key: 'unit', label: 'Unidad', type: 'select', required: true, options: ['m2', 'ml', 'u'].map((u) => ({ value: u, label: u })) },
      { key: 'hours_per_unit', label: 'Horas por unidad', type: 'number', required: true },
      { key: 'is_active', label: 'Activa', type: 'bool' },
      { key: 'price', label: 'Precio inicial por unidad', type: 'number', hidden: !!t },
      { key: 'valid_from', label: 'Vigente desde', type: 'date', hidden: !!t },
    ];
    this.open(t ? 'Editar tarea' : 'Nueva tarea de mano de obra', fields, t ?? { unit: 'm2', is_active: true, trade_id: this.tradeFilter(), valid_from: today() },
      (v) => this.catalog.saveLaborTask({ ...v, id: t?.id } as Partial<LaborTask>));
  }

  remove(kind: 'trade' | 'material' | 'task' | 'workItem', id: number): void {
    const req = { trade: () => this.catalog.deleteTrade(id), material: () => this.catalog.deleteMaterial(id), task: () => this.catalog.deleteLaborTask(id), workItem: () => this.catalog.deleteWorkItem(id) }[kind]();
    req.subscribe({ next: (r) => { this.notify.ok(r?.message ?? 'Eliminado.'); this.load(); }, error: (e) => this.notify.error(e) });
  }

  private open(title: string, fields: FormField[], value: object, save: (v: Record<string, unknown>) => Observable<unknown>): void {
    this.dialog.open(FormDialogComponent, { width: '620px', data: { title, fields, value: { ...value }, save } })
      .afterClosed().subscribe((r) => { if (r) { this.notify.ok('Guardado.'); this.load(); } });
  }
}
